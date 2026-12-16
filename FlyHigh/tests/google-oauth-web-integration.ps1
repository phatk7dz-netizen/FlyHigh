$ErrorActionPreference = 'Stop'
$root = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$php = 'D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe'
$port = 18921
$origin = "http://127.0.0.1:$port"
if (-not (Test-Path -LiteralPath $php)) { throw 'PHP CLI was not found.' }
if (Test-Path -LiteralPath (Join-Path $root 'FlyHigh\.env')) {
    throw 'The isolated test will not read or override FlyHigh/.env.'
}

$tempRoot = Join-Path ([System.IO.Path]::GetTempPath()) ('flyhigh-google-web-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $tempRoot | Out-Null
$routerPath = Join-Path $tempRoot 'router.php'
$stdoutPath = Join-Path $tempRoot 'server.out'
$stderrPath = Join-Path $tempRoot 'server.err'
$rootForPhp = $root.Replace('\', '/')
$router = @'
<?php
$webRoot = '__WEB_ROOT__';
$requestPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$candidate = realpath($webRoot . DIRECTORY_SEPARATOR . ltrim($requestPath, '/\\'));
$base = realpath($webRoot);
if ($candidate !== false && $base !== false && str_starts_with($candidate, $base . DIRECTORY_SEPARATOR) && is_file($candidate)) return false;
require $webRoot . DIRECTORY_SEPARATOR . 'index.php';
'@.Replace('__WEB_ROOT__', $rootForPhp)
Set-Content -LiteralPath $routerPath -Value $router -Encoding utf8

$environmentNames = @('GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'GOOGLE_REDIRECT_URI')
$previousEnvironment = @{}
foreach ($name in $environmentNames) { $previousEnvironment[$name] = [Environment]::GetEnvironmentVariable($name, 'Process') }
$server = $null
$session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$passed = 0
$failed = 0

function Assert-True([bool]$condition, [string]$name) {
    if ($condition) { $script:passed++; Write-Output "PASS $name" }
    else { $script:failed++; Write-Output "FAIL $name" }
}

try {
    $env:GOOGLE_CLIENT_ID = 'test-only-google-client-id'
    $env:GOOGLE_CLIENT_SECRET = 'test-only-google-client-secret'
    $env:GOOGLE_REDIRECT_URI = "$origin/auth/google/callback"
    $server = Start-Process -FilePath $php `
        -ArgumentList @('-S', "127.0.0.1:$port", '-t', $root, $routerPath) `
        -WorkingDirectory $root -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput $stdoutPath -RedirectStandardError $stderrPath

    $ready = $false
    for ($attempt = 0; $attempt -lt 40; $attempt++) {
        try { $null = Invoke-WebRequest -Uri "$origin/login" -WebSession $session -UseBasicParsing -TimeoutSec 2; $ready = $true; break }
        catch { Start-Sleep -Milliseconds 250 }
    }
    if (-not $ready) { throw 'The isolated Google OAuth web test server did not become ready.' }

    $page = Invoke-WebRequest -Uri "$origin/login" -WebSession $session -UseBasicParsing -TimeoutSec 10
    $csrfMatch = [regex]::Match($page.Content, 'name="_csrf"\s+value="([a-f0-9]{64})"')
    Assert-True $csrfMatch.Success 'OAuth start page exposes the session CSRF token'
    if (-not $csrfMatch.Success) { throw 'CSRF token was not rendered.' }

    $authorizationLocation = ''
    $startRequest = [System.Net.HttpWebRequest]::Create("$origin/auth/google/start")
    $startRequest.Method = 'POST'
    $startRequest.AllowAutoRedirect = $false
    $startRequest.CookieContainer = $session.Cookies
    $startRequest.ContentType = 'application/x-www-form-urlencoded'
    $startRequest.Timeout = 10000
    $body = '_csrf=' + [Uri]::EscapeDataString($csrfMatch.Groups[1].Value) + '&source=login'
    $bodyBytes = [System.Text.Encoding]::UTF8.GetBytes($body)
    $startRequest.ContentLength = $bodyBytes.Length
    $requestStream = $startRequest.GetRequestStream()
    try { $requestStream.Write($bodyBytes, 0, $bodyBytes.Length) } finally { $requestStream.Dispose() }
    try { $startResponse = $startRequest.GetResponse() }
    catch [System.Net.WebException] { $startResponse = $_.Exception.Response }
    if ($null -ne $startResponse) {
        $authorizationLocation = [string]$startResponse.Headers['Location']
        $startResponse.Close()
    }
    $authorizationUri = $null
    $validAuthorizationUri = [Uri]::TryCreate($authorizationLocation, [UriKind]::Absolute, [ref]$authorizationUri)
    $authorizationParameters = @{}
    if ($validAuthorizationUri) {
        foreach ($pair in $authorizationUri.Query.TrimStart('?').Split('&')) {
            $parts = $pair.Split('=', 2)
            if ($parts.Count -eq 2) {
                $authorizationParameters[[Uri]::UnescapeDataString($parts[0])] = [Uri]::UnescapeDataString($parts[1])
            }
        }
    }
    Assert-True ($validAuthorizationUri -and $authorizationUri.Host -eq 'accounts.google.com' `
        -and $authorizationParameters['response_type'] -eq 'code' `
        -and $authorizationParameters['code_challenge_method'] -eq 'S256' `
        -and $authorizationParameters['state'].Length -eq 64 `
        -and $authorizationParameters['nonce'].Length -eq 64) 'OAuth start redirects with state nonce and PKCE S256'

    if ($validAuthorizationUri) {
        $state = [Uri]::EscapeDataString($authorizationParameters['state'])
        $cancelled = Invoke-WebRequest -Uri "$origin/auth/google/callback?state=$state&error=access_denied" `
            -WebSession $session -UseBasicParsing -TimeoutSec 10 -MaximumRedirection 5
        $cancelMessage = [System.Text.Encoding]::UTF8.GetString([Convert]::FromBase64String('QuG6oW4gxJHDoyBo4buneSB4w6FjIHRo4buxYyBHb29nbGUu'))
        Assert-True ($cancelled.Content.Contains($cancelMessage)) 'Google access_denied callback shows a cancellation message'

        $replay = Invoke-WebRequest -Uri "$origin/auth/google/callback?state=$state&error=access_denied" `
            -WebSession $session -UseBasicParsing -TimeoutSec 10 -MaximumRedirection 5
        $replayMessage = [System.Text.Encoding]::UTF8.GetString([Convert]::FromBase64String('UGhpw6puIHjDoWMgdGjhu7FjIEdvb2dsZSBraMO0bmcgaOG7o3AgbOG7hyBob+G6t2MgxJHDoyBo4bq/dCBo4bqhbi4='))
        Assert-True ($replay.Content.Contains($replayMessage)) 'OAuth callback replay is rejected'
    }

    $badCsrfSession = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $badCsrfPage = Invoke-WebRequest -Uri "$origin/login" -WebSession $badCsrfSession -UseBasicParsing -TimeoutSec 10
    $badCsrf = $false
    $badCsrfRequest = [System.Net.HttpWebRequest]::Create("$origin/auth/google/start")
    $badCsrfRequest.Method = 'POST'
    $badCsrfRequest.AllowAutoRedirect = $false
    $badCsrfRequest.CookieContainer = $badCsrfSession.Cookies
    $badCsrfRequest.ContentType = 'application/x-www-form-urlencoded'
    $badCsrfRequest.Timeout = 10000
    $badCsrfBody = '_csrf=' + ('0' * 64) + '&source=register'
    $badCsrfBytes = [System.Text.Encoding]::UTF8.GetBytes($badCsrfBody)
    $badCsrfRequest.ContentLength = $badCsrfBytes.Length
    $badCsrfStream = $badCsrfRequest.GetRequestStream()
    try { $badCsrfStream.Write($badCsrfBytes, 0, $badCsrfBytes.Length) } finally { $badCsrfStream.Dispose() }
    try { $badCsrfResponse = $badCsrfRequest.GetResponse() }
    catch [System.Net.WebException] { $badCsrfResponse = $_.Exception.Response }
    $badCsrf = $null -ne $badCsrfResponse -and [int]$badCsrfResponse.StatusCode -eq 403
    if ($badCsrfResponse) { $badCsrfResponse.Close() }
    Assert-True $badCsrf 'OAuth start rejects a forged CSRF token'
} catch {
    Write-Output ('ERROR ' + $_.Exception.GetType().Name)
    throw
} finally {
    foreach ($name in $environmentNames) {
        [Environment]::SetEnvironmentVariable($name, $previousEnvironment[$name], 'Process')
    }
    if ($server -and -not $server.HasExited) { Stop-Process -Id $server.Id -Force -ErrorAction SilentlyContinue }
    Start-Sleep -Milliseconds 400
    if (Test-Path -LiteralPath $tempRoot) { Remove-Item -LiteralPath $tempRoot -Recurse -Force -ErrorAction SilentlyContinue }
}

Write-Output "RESULT passed=$passed failed=$failed"
if ($failed -gt 0) { exit 1 }
