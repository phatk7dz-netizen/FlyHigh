$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$php = 'D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe'
$mysql = 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe'
if (!(Test-Path $php) -or !(Test-Path $mysql)) { throw 'Laragon PHP CLI or MySQL client was not found.' }

$envValues = @{}
Get-Content (Join-Path $projectRoot '.env') | ForEach-Object {
    if ($_ -match '^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=(.*)$') {
        $envValues[$matches[1]] = $matches[2].Trim().Trim('"').Trim("'")
    }
}
$mysqlArgs = @('--protocol=TCP', "--host=$($envValues['DB_HOST'])", "--port=$($envValues['DB_PORT'])", "--user=$($envValues['DB_USER'])", '--batch', '--raw', '--skip-column-names')
if ($envValues['DB_PASSWORD']) { $env:MYSQL_PWD = $envValues['DB_PASSWORD'] }

$suffix = [Guid]::NewGuid().ToString('N').Substring(0, 12)
$migrationDb = "flyhigh_otp_test_mig_$suffix"
$freshDb = "flyhigh_otp_test_fresh_$suffix"
$oldDbName = $env:DB_NAME
$oldMysqlPwd = $env:MYSQL_PWD
$oldOtpPort = $env:OTP_TEST_HTTP_PORT
$oldSessionPath = $env:OTP_TEST_SESSION_PATH
$serverProcess = $null
$serverStdout = Join-Path $env:TEMP "flyhigh-otp-server-$suffix.out.log"
$serverStderr = Join-Path $env:TEMP "flyhigh-otp-server-$suffix.err.log"
$sessionPath = Join-Path $env:TEMP "flyhigh-otp-session-$suffix"

function Invoke-MySql([string]$sql) {
    & $mysql @mysqlArgs "--execute=$sql"
    if ($LASTEXITCODE -ne 0) { throw 'MySQL command failed.' }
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
  status VARCHAR(30) NOT NULL DEFAULT 'active',
  email_verified_at DATETIME NULL,
  phone VARCHAR(30) NULL,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id)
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
INSERT INTO registration_otps (full_name,email,password_hash,otp_hash,expires_at,resend_available_at,updated_at)
VALUES ('Legacy Test','legacy-migration@example.com','hash','hash',DATE_ADD(NOW(), INTERVAL 5 MINUTE),DATE_ADD(NOW(), INTERVAL 60 SECOND),NOW());
"@
    Invoke-MySql $legacySql

    $migrationSql = (Get-Content (Join-Path $projectRoot 'database\migrations\2026_12_03_registration_otp_send_logs.sql') -Raw).Replace('`flyhigh`', ('`' + $migrationDb + '`'))
    Invoke-MySql $migrationSql
    $seedCount = (& $mysql @mysqlArgs "--database=$migrationDb" '--execute=SELECT COUNT(*) FROM registration_otp_send_logs;') | Select-Object -First 1
    if ($LASTEXITCODE -ne 0 -or [int]$seedCount -lt 1) { throw 'Migration did not create and seed the send history table.' }
    Write-Output 'PASS: migration creates send history and seeds the known recent send'

    $freshSql = (Get-Content (Join-Path $projectRoot 'database\flyhigh_schema.sql') -Raw).Replace('`flyhigh`', ('`' + $freshDb + '`'))
    Invoke-MySql $freshSql
    $freshTable = (& $mysql @mysqlArgs "--database=$freshDb" '--execute=SHOW TABLES LIKE ''registration_otp_send_logs'';') | Select-Object -First 1
    if ($LASTEXITCODE -ne 0 -or $freshTable -ne 'registration_otp_send_logs') { throw 'Fresh schema is missing the send history table.' }
    Write-Output 'PASS: fresh schema includes registration_otp_send_logs'

    $lintFiles = @(
        'app\Controllers\AuthController.php',
        'app\Models\RegistrationOtp.php',
        'app\Views\auth\verify-otp.php',
        'tools\registration_otp_integration.php',
        'tools\registration_otp_concurrency_worker.php'
    )
    foreach ($relativePath in $lintFiles) {
        & $php -l (Join-Path $projectRoot $relativePath)
        if ($LASTEXITCODE -ne 0) { throw "PHP syntax check failed: $relativePath" }
    }

    $env:DB_NAME = $migrationDb
    New-Item -ItemType Directory -Path $sessionPath -Force | Out-Null
    $env:OTP_TEST_SESSION_PATH = $sessionPath
    $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, 0)
    $listener.Start()
    $httpPort = $listener.LocalEndpoint.Port
    $listener.Stop()
    $env:OTP_TEST_HTTP_PORT = [string]$httpPort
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
    if (!$serverReady) { throw 'Local PHP test server did not start.' }

    & $php (Join-Path $projectRoot 'tools\registration_otp_integration.php')
    if ($LASTEXITCODE -ne 0) { throw 'OTP integration tests failed.' }
} finally {
    if ($serverProcess -and !$serverProcess.HasExited) {
        Stop-Process -Id $serverProcess.Id -Force -ErrorAction SilentlyContinue
        $null = $serverProcess.WaitForExit(5000)
    }
    try { Invoke-MySql "DROP DATABASE IF EXISTS $migrationDb;" } catch { Write-Warning 'Could not clean the isolated migration test database.' }
    try { Invoke-MySql "DROP DATABASE IF EXISTS $freshDb;" } catch { Write-Warning 'Could not clean the isolated fresh-schema test database.' }
    if ($null -ne $oldDbName) { $env:DB_NAME = $oldDbName } else { Remove-Item Env:\DB_NAME -ErrorAction SilentlyContinue }
    if ($null -ne $oldMysqlPwd) { $env:MYSQL_PWD = $oldMysqlPwd } else { Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue }
    if ($null -ne $oldOtpPort) { $env:OTP_TEST_HTTP_PORT = $oldOtpPort } else { Remove-Item Env:\OTP_TEST_HTTP_PORT -ErrorAction SilentlyContinue }
    if ($null -ne $oldSessionPath) { $env:OTP_TEST_SESSION_PATH = $oldSessionPath } else { Remove-Item Env:\OTP_TEST_SESSION_PATH -ErrorAction SilentlyContinue }
    Remove-Item $serverStdout,$serverStderr -Force -ErrorAction SilentlyContinue
    if (Test-Path -LiteralPath $sessionPath) {
        Get-ChildItem -LiteralPath $sessionPath -File | Remove-Item -Force
        Remove-Item -LiteralPath $sessionPath -Force
    }
}
