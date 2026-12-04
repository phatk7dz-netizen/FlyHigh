$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$php = 'D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe'
$mysql = 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe'
if (!(Test-Path -LiteralPath $php) -or !(Test-Path -LiteralPath $mysql)) { throw 'Laragon PHP CLI or MySQL client was not found.' }

$envValues = @{}
Get-Content -Encoding utf8 (Join-Path $projectRoot '.env') | ForEach-Object {
    if ($_ -match '^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=(.*)$') {
        $envValues[$matches[1]] = $matches[2].Trim().Trim('"').Trim("'")
    }
}
$mysqlArgs = @('--protocol=TCP', "--host=$($envValues['DB_HOST'])", "--port=$($envValues['DB_PORT'])", "--user=$($envValues['DB_USER'])", '--batch', '--raw', '--skip-column-names')
$oldMysqlPwd = [Environment]::GetEnvironmentVariable('MYSQL_PWD', 'Process')
if ($envValues['DB_PASSWORD']) { $env:MYSQL_PWD = $envValues['DB_PASSWORD'] }

$suffix = [Guid]::NewGuid().ToString('N').Substring(0, 12)
$migrationDb = "flyhigh_password_reset_test_mig_$suffix"
$freshDb = "flyhigh_password_reset_test_fresh_$suffix"
$savedNames = @('DB_NAME','MYSQL_PWD','PASSWORD_RESET_TEST_HTTP_PORT','PASSWORD_RESET_TEST_SESSION_PATH','SMTP_HOST','SMTP_PORT','SMTP_USERNAME','SMTP_PASSWORD','SMTP_FROM_EMAIL')
$oldValues = @{}
foreach ($name in $savedNames) { $oldValues[$name] = [Environment]::GetEnvironmentVariable($name, 'Process') }
$oldValues['MYSQL_PWD'] = $oldMysqlPwd
$sessionPath = Join-Path $env:TEMP "flyhigh-password-reset-session-$suffix"
$serverStdout = Join-Path $env:TEMP "flyhigh-password-reset-server-$suffix.out.log"
$serverStderr = Join-Path $env:TEMP "flyhigh-password-reset-server-$suffix.err.log"
$serverProcess = $null

function Invoke-MySql([string]$sql, [string]$database = '') {
    $arguments = @($mysqlArgs)
    if ($database -ne '') { $arguments += "--database=$database" }
    $arguments += "--execute=$sql"
    & $mysql @arguments | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'MySQL command failed for a disposable password reset test database.' }
}

function Get-MySqlScalar([string]$sql, [string]$database) {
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
  password VARCHAR(255) NULL,
  google_id VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
  status VARCHAR(30) NOT NULL DEFAULT 'active',
  email_verified_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_password_reset_test_user_role FOREIGN KEY (role_id) REFERENCES roles(id)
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
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT INTO roles (name) VALUES ('customer'), ('staff'), ('admin');
INSERT INTO users (role_id, full_name, email, password) VALUES (1, 'Legacy User', 'legacy-preserved@example.test', 'legacy-hash');
INSERT INTO registration_otps (full_name, email, password_hash, otp_hash, expires_at, resend_available_at)
VALUES ('Legacy Pending', 'legacy-pending@example.test', 'legacy-password-hash', 'legacy-otp-hash', DATE_ADD(NOW(), INTERVAL 5 MINUTE), DATE_ADD(NOW(), INTERVAL 1 MINUTE));
"@
    Invoke-MySql $legacySql

    $migrationPath = Join-Path $projectRoot 'database\migrations\2026_12_04_password_reset_otps.sql'
    $migrationSql = (Get-Content -LiteralPath $migrationPath -Raw -Encoding utf8).Replace('`flyhigh`', ('`' + $migrationDb + '`'))
    Invoke-MySql $migrationSql
    Invoke-MySql $migrationSql
    $createdTables = Get-MySqlScalar "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('password_reset_otps','password_reset_otp_send_logs')" $migrationDb
    $preservedRows = Get-MySqlScalar "SELECT COUNT(*) FROM users WHERE email='legacy-preserved@example.test' AND password='legacy-hash'" $migrationDb
    $preservedPending = Get-MySqlScalar "SELECT COUNT(*) FROM registration_otps WHERE email='legacy-pending@example.test' AND otp_hash='legacy-otp-hash'" $migrationDb
    if ([int]$createdTables -ne 2 -or [int]$preservedRows -ne 1 -or [int]$preservedPending -ne 1) { throw 'Password reset migration failed or changed existing user/registration OTP data.' }
    Write-Output 'PASS: migration is repeatable and preserves existing users and registration OTP rows'

    $freshSql = (Get-Content -LiteralPath (Join-Path $projectRoot 'database\flyhigh_schema.sql') -Raw -Encoding utf8).Replace('`flyhigh`', ('`' + $freshDb + '`'))
    Invoke-MySql $freshSql
    $freshTables = Get-MySqlScalar "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('password_reset_otps','password_reset_otp_send_logs')" $freshDb
    if ([int]$freshTables -ne 2) { throw 'Fresh schema does not include password reset tables.' }
    Write-Output 'PASS: fresh schema includes both password reset tables'

    $phpFiles = @(
        'app\Controllers\AuthController.php',
        'app\Models\PasswordResetOtp.php',
        'app\Services\OtpMailer.php',
        'app\Views\auth\forgot-password.php',
        'app\Views\auth\forgot-password-verify.php',
        'app\Views\auth\reset-password.php',
        'routes\web.php',
        'tools\password_reset_integration.php'
    )
    foreach ($relativePath in $phpFiles) {
        & $php -l (Join-Path $projectRoot $relativePath)
        if ($LASTEXITCODE -ne 0) { throw "PHP syntax check failed: $relativePath" }
    }

    $env:DB_NAME = $migrationDb
    $env:SMTP_HOST = '127.0.0.1'
    $env:SMTP_PORT = '1'
    $env:SMTP_USERNAME = 'password-reset-test'
    $env:SMTP_PASSWORD = 'password-reset-test'
    $env:SMTP_FROM_EMAIL = 'password-reset@example.test'
    New-Item -ItemType Directory -Path $sessionPath -Force | Out-Null
    $env:PASSWORD_RESET_TEST_SESSION_PATH = $sessionPath
    $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, 0)
    $listener.Start()
    $httpPort = $listener.LocalEndpoint.Port
    $listener.Stop()
    $env:PASSWORD_RESET_TEST_HTTP_PORT = [string]$httpPort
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
    if (!$serverReady) { throw 'Local password reset test server did not start.' }

    & $php (Join-Path $projectRoot 'tools\password_reset_integration.php')
    if ($LASTEXITCODE -ne 0) { throw 'Password reset integration tests failed.' }
} finally {
    if ($serverProcess -and !$serverProcess.HasExited) {
        Stop-Process -Id $serverProcess.Id -Force -ErrorAction SilentlyContinue
        $null = $serverProcess.WaitForExit(5000)
    }
    try { Invoke-MySql "DROP DATABASE IF EXISTS $migrationDb; DROP DATABASE IF EXISTS $freshDb;" } catch { Write-Warning 'Could not clean one of the isolated password reset test databases.' }
    foreach ($name in $oldValues.Keys) {
        if ($null -ne $oldValues[$name]) { [Environment]::SetEnvironmentVariable($name, $oldValues[$name], 'Process') }
        else { Remove-Item -LiteralPath "Env:\$name" -ErrorAction SilentlyContinue }
    }
    Remove-Item -LiteralPath $serverStdout,$serverStderr -Force -ErrorAction SilentlyContinue
    if (Test-Path -LiteralPath $sessionPath) {
        Get-ChildItem -LiteralPath $sessionPath -File | Remove-Item -Force
        Remove-Item -LiteralPath $sessionPath -Force
    }
}
