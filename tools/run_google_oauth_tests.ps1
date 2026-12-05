$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$php = 'D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe'
$mysql = 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe'
if (!(Test-Path $php) -or !(Test-Path $mysql)) { throw 'Laragon PHP CLI or MySQL client was not found.' }

$envValues = @{}
Get-Content -LiteralPath (Join-Path $projectRoot '.env') -Encoding utf8 | ForEach-Object {
    if ($_ -match '^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=(.*)$') {
        $envValues[$matches[1]] = $matches[2].Trim().Trim('"').Trim("'")
    }
}
$mysqlArgs = @(
    '--protocol=TCP',
    "--host=$(if ($envValues['DB_HOST']) { $envValues['DB_HOST'] } else { '127.0.0.1' })",
    "--port=$(if ($envValues['DB_PORT']) { $envValues['DB_PORT'] } else { '3306' })",
    "--user=$(if ($envValues['DB_USER']) { $envValues['DB_USER'] } else { 'root' })",
    '--batch', '--raw', '--skip-column-names'
)

$suffix = [Guid]::NewGuid().ToString('N').Substring(0, 12)
$migrationDb = "flyhigh_google_test_mig_$suffix"
$freshDb = "flyhigh_google_test_fresh_$suffix"
$oldValues = @{}
foreach ($key in @('DB_NAME','MYSQL_PWD','GOOGLE_CLIENT_ID','GOOGLE_CLIENT_SECRET','GOOGLE_REDIRECT_URI','GOOGLE_TEST_HTTP_PORT','GOOGLE_TEST_SESSION_PATH')) {
    $oldValues[$key] = [Environment]::GetEnvironmentVariable($key, 'Process')
}
if ($envValues['DB_PASSWORD']) { $env:MYSQL_PWD = $envValues['DB_PASSWORD'] }
$serverProcess = $null
$sessionPath = Join-Path $env:TEMP "flyhigh-google-session-$suffix"
$serverStdout = Join-Path $env:TEMP "flyhigh-google-server-$suffix.out.log"
$serverStderr = Join-Path $env:TEMP "flyhigh-google-server-$suffix.err.log"

function Invoke-MySql([string]$sql, [string]$database = '') {
    $arguments = @($mysqlArgs)
    if ($database -ne '') { $arguments += "--database=$database" }
    $arguments += "--execute=$sql"
    & $mysql @arguments | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'MySQL command failed for a disposable OAuth test database.' }
}

function Invoke-MySqlScalar([string]$sql, [string]$database) {
    $arguments = @($mysqlArgs) + "--database=$database" + "--execute=$sql"
    $result = & $mysql @arguments
    if ($LASTEXITCODE -ne 0) { throw 'MySQL verification query failed.' }
    return ([string]($result | Select-Object -First 1)).Trim()
}

try {
    $legacySql = @"
CREATE DATABASE $migrationDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE $migrationDb;
CREATE TABLE roles (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50) NOT NULL UNIQUE) ENGINE=InnoDB;
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_id INT UNSIGNED NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  birth_date DATE NULL,
  gender VARCHAR(30) NULL,
  address VARCHAR(255) NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'active',
  email_verified_at DATETIME NULL,
  phone VARCHAR(30) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
) ENGINE=InnoDB;
CREATE TABLE registration_otps (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(30) NULL,
  password_hash VARCHAR(255) NOT NULL,
  otp_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  resend_available_at DATETIME NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_registration_otps_expiry (expires_at)
) ENGINE=InnoDB;
INSERT INTO roles (name) VALUES ('customer'), ('staff'), ('admin');
INSERT INTO users (role_id, full_name, email, password) VALUES (1, 'Legacy Account', 'legacy-google-migration@example.test', 'legacy-password-hash');
"@
    Invoke-MySql $legacySql

    $migrationSql = (Get-Content -LiteralPath (Join-Path $projectRoot 'database\migrations\2026_12_03_google_oauth_users.sql') -Raw -Encoding utf8).Replace('`flyhigh`', ('`' + $migrationDb + '`'))
    Invoke-MySql $migrationSql $migrationDb
    Invoke-MySql $migrationSql $migrationDb
    $passwordNullable = Invoke-MySqlScalar "SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='password'" $migrationDb
    $googleUnique = Invoke-MySqlScalar "SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='google_id' AND NON_UNIQUE=0" $migrationDb
    $preserved = Invoke-MySqlScalar "SELECT COUNT(*) FROM users WHERE email='legacy-google-migration@example.test' AND password='legacy-password-hash'" $migrationDb
    if ($passwordNullable -ne 'YES' -or [int]$googleUnique -lt 1 -or [int]$preserved -ne 1) { throw 'Google migration did not preserve the legacy row or create the expected schema.' }
    Write-Output 'PASS: Google migration is repeatable, adds nullable password support and unique google_id, and preserves legacy data'

    $freshSql = (Get-Content -LiteralPath (Join-Path $projectRoot 'database\flyhigh_schema.sql') -Raw -Encoding utf8).Replace('`flyhigh`', ('`' + $freshDb + '`'))
    Invoke-MySql $freshSql
    $freshFields = Invoke-MySqlScalar "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME IN ('google_id','avatar_url') AND IS_NULLABLE='YES'" $freshDb
    if ([int]$freshFields -ne 2) { throw 'Fresh schema does not include nullable Google fields.' }
    Write-Output 'PASS: fresh schema contains nullable google_id and avatar_url and permits a NULL password'

    $env:DB_NAME = $migrationDb
    $env:GOOGLE_CLIENT_ID = 'oauth-test-client-id.apps.googleusercontent.com'
    $env:GOOGLE_CLIENT_SECRET = 'oauth-test-client-secret'
    New-Item -ItemType Directory -Path $sessionPath -Force | Out-Null
    $env:GOOGLE_TEST_SESSION_PATH = $sessionPath
    $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, 0)
    $listener.Start()
    $httpPort = $listener.LocalEndpoint.Port
    $listener.Stop()
    $env:GOOGLE_TEST_HTTP_PORT = [string]$httpPort
    $env:GOOGLE_REDIRECT_URI = "http://localhost:$httpPort/auth/google/callback"
    $serverProcess = Start-Process -FilePath $php -ArgumentList @('-d', "session.save_path=$sessionPath", '-S', "127.0.0.1:$httpPort", '-t', 'public', 'public/index.php') -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput $serverStdout -RedirectStandardError $serverStderr
    $serverReady = $false
    for ($i = 0; $i -lt 50; $i++) {
        try {
            $probe = [System.Net.Sockets.TcpClient]::new()
            $probe.Connect('127.0.0.1', $httpPort)
            $probe.Dispose()
            $serverReady = $true
            break
        } catch { Start-Sleep -Milliseconds 100 }
    }
    if (!$serverReady) { throw 'Local PHP OAuth test server did not start.' }

    $phpFiles = @(
        'app\Controllers\AuthController.php',
        'app\Controllers\GoogleAuthController.php',
        'app\Controllers\AccountController.php',
        'app\Models\User.php',
        'app\Services\GoogleOAuthService.php',
        'app\Views\auth\login.php',
        'app\Views\auth\register.php',
        'app\Views\auth\google-button.php',
        'app\Views\auth\account-google.php',
        'app\Views\layouts\header.php',
        'routes\web.php',
        'tools\google_oauth_integration.php',
        'tools\google_oauth_concurrency_worker.php'
    )
    foreach ($relativePath in $phpFiles) {
        & $php -l (Join-Path $projectRoot $relativePath)
        if ($LASTEXITCODE -ne 0) { throw "PHP syntax check failed: $relativePath" }
    }
    & $php (Join-Path $projectRoot 'tools\google_oauth_integration.php')
    if ($LASTEXITCODE -ne 0) { throw 'Google OAuth integration tests failed.' }

    if ($serverProcess -and !$serverProcess.HasExited) {
        Stop-Process -Id $serverProcess.Id -Force -ErrorAction SilentlyContinue
        $null = $serverProcess.WaitForExit(5000)
    }
    $serverProcess = $null
    $serverProcess = Start-Process -FilePath $php -ArgumentList @('-d', "session.save_path=$sessionPath", '-S', "127.0.0.1:$httpPort", 'index.php') -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput $serverStdout -RedirectStandardError $serverStderr
    $serverReady = $false
    for ($i = 0; $i -lt 50; $i++) {
        try {
            $probe = [System.Net.Sockets.TcpClient]::new()
            $probe.Connect('127.0.0.1', $httpPort)
            $probe.Dispose()
            $serverReady = $true
            break
        } catch { Start-Sleep -Milliseconds 100 }
    }
    if (!$serverReady) { throw 'Root front-controller test server did not start.' }

    $rootLogin = Invoke-WebRequest -Uri "http://127.0.0.1:$httpPort/login" -UseBasicParsing
    if ($rootLogin.StatusCode -ne 200 -or $rootLogin.Content -notmatch 'href="/public/assets/css/app\.css"') {
        throw 'Root front controller did not render the expected login page and stylesheet URL.'
    }
    $rootCss = Invoke-WebRequest -Uri "http://127.0.0.1:$httpPort/public/assets/css/app.css" -UseBasicParsing
    $rootJs = Invoke-WebRequest -Uri "http://127.0.0.1:$httpPort/public/assets/js/app.js" -UseBasicParsing
    if ($rootCss.StatusCode -ne 200 -or $rootCss.Content -notmatch ':root' -or
        $rootJs.StatusCode -ne 200 -or $rootJs.Content -notmatch 'data-otp-input') {
        throw 'Root front controller failed to serve public CSS or JavaScript assets.'
    }
    Write-Output 'PASS: root front controller serves CSS and JavaScript assets for the Laragon local setup'
} finally {
    if ($serverProcess -and !$serverProcess.HasExited) {
        Stop-Process -Id $serverProcess.Id -Force -ErrorAction SilentlyContinue
        $null = $serverProcess.WaitForExit(5000)
    }
    try { Invoke-MySql "DROP DATABASE IF EXISTS $migrationDb; DROP DATABASE IF EXISTS $freshDb;" } catch { Write-Warning 'Could not clean one of the isolated Google OAuth test databases.' }
    foreach ($key in $oldValues.Keys) {
        if ($null -ne $oldValues[$key]) { [Environment]::SetEnvironmentVariable($key, $oldValues[$key], 'Process') }
        else { Remove-Item -LiteralPath "Env:\$key" -ErrorAction SilentlyContinue }
    }
    Remove-Item -LiteralPath $serverStdout,$serverStderr -Force -ErrorAction SilentlyContinue
    if (Test-Path -LiteralPath $sessionPath) {
        Get-ChildItem -LiteralPath $sessionPath -File | Remove-Item -Force
        Remove-Item -LiteralPath $sessionPath -Force
    }
}
