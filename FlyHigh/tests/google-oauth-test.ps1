$php = 'D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe'
$phpConfig = 'D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\extras\ssl\openssl.cnf'
if (-not (Test-Path -LiteralPath $php)) { throw 'PHP CLI was not found.' }
if (-not (Test-Path -LiteralPath $phpConfig)) { throw 'PHP OpenSSL configuration was not found.' }

$previousOpenSslConfig = [Environment]::GetEnvironmentVariable('OPENSSL_CONF', 'Process')
try {
    $env:OPENSSL_CONF = $phpConfig
    & $php (Join-Path $PSScriptRoot 'google-oauth-service-test.php')
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    & $php (Join-Path $PSScriptRoot 'google-oauth-db-test.php')
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    & (Join-Path $PSScriptRoot 'google-oauth-web-integration.ps1')
    exit $LASTEXITCODE
}
finally {
    [Environment]::SetEnvironmentVariable('OPENSSL_CONF', $previousOpenSslConfig, 'Process')
}
