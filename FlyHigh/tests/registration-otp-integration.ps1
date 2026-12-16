$repoRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$php = 'D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe'
$dbHelper = Join-Path $PSScriptRoot 'registration-otp-db-test.php'
$smtpServerScript = Join-Path $PSScriptRoot 'mock-smtp-server.php'
if (-not (Test-Path -LiteralPath $php)) { throw 'PHP CLI was not found.' }
if (Test-Path -LiteralPath (Join-Path $repoRoot 'FlyHigh\.env')) {
    throw 'The isolated worktree contains FlyHigh/.env; the test runner will not read or override it.'
}

$noMailPort = 18681
$mailPort = 18682
$smtpPort = 18683
$controlPort = 18684
$token = [guid]::NewGuid().ToString('N')
$tempRoot = Join-Path ([System.IO.Path]::GetTempPath()) ('flyhigh-registration-test-' + [guid]::NewGuid().ToString('N'))
$noMailApp = $null
$app = $null
$smtp = $null
$emails = [System.Collections.Generic.List[string]]::new()
$envNames = @('APP_ENV','FLYHIGH_OTP_MOCK','FLYHIGH_SMTP_URL','FLYHIGH_SMTP_FROM','FLYHIGH_SMTP_USER','FLYHIGH_SMTP_PASSWORD')
$oldEnvironment = @{}
foreach ($name in $envNames) { $oldEnvironment[$name] = [Environment]::GetEnvironmentVariable($name, 'Process') }

function Assert-True([bool]$value, [string]$name) {
    if (-not $value) { throw "FAIL $name" }
    Write-Output "PASS $name"
}

function Start-App([int]$port, [string]$logBase) {
    return Start-Process -FilePath $php `
        -ArgumentList @('-d', "sys_temp_dir=$tempRoot", '-S', "127.0.0.1:$port", '-t', $repoRoot, (Join-Path $repoRoot 'index.php')) `
        -WorkingDirectory $repoRoot -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput ($logBase + '.out') -RedirectStandardError ($logBase + '.err')
}

function Wait-App([int]$port) {
    for ($attempt = 0; $attempt -lt 40; $attempt++) {
        try { Invoke-WebRequest -Uri "http://127.0.0.1:$port/register" -UseBasicParsing -TimeoutSec 2 | Out-Null; return }
        catch { Start-Sleep -Milliseconds 250 }
    }
    throw "The local test app on port $port did not become ready."
}

function Get-Page($session, [int]$port, [string]$path) {
    return Invoke-WebRequest -Uri "http://127.0.0.1:$port$path" -WebSession $session -UseBasicParsing -TimeoutSec 10
}

function Post-Page($session, [int]$port, [string]$path, [hashtable]$data) {
    try {
        return Invoke-WebRequest -Uri "http://127.0.0.1:$port$path" -Method Post -WebSession $session `
            -Body $data -UseBasicParsing -TimeoutSec 15 -MaximumRedirection 5
    } catch {
        $response = $_.Exception.Response
        if ($null -eq $response) { throw }
        if ($response.GetType().FullName -eq 'System.Net.Http.HttpResponseMessage') {
            $content = $response.Content.ReadAsStringAsync().GetAwaiter().GetResult()
            return [pscustomobject]@{ StatusCode = [int]$response.StatusCode; Content = $content; BaseResponse = $response }
        }
        $reader = [System.IO.StreamReader]::new($response.GetResponseStream())
        try { $content = $reader.ReadToEnd() } finally { $reader.Dispose() }
        return [pscustomobject]@{ StatusCode = [int]$response.StatusCode; Content = $content; BaseResponse = $response }
    }
}

function Get-Csrf([string]$html) {
    if ($html -notmatch 'name="csrf"\s+value="([a-f0-9]+)"') { throw 'CSRF field was not rendered.' }
    return $Matches[1]
}

function New-TestEmail([string]$prefix) {
    $email = $prefix + '-' + [guid]::NewGuid().ToString('N') + '@flyhigh.invalid'
    $emails.Add($email)
    return $email
}

function Get-DbState([string]$email, [string]$candidate = '') {
    $encoded = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($email))
    if ($candidate) { $json = $candidate | & $php $dbHelper 'inspect' $encoded }
    else { $json = & $php $dbHelper 'inspect' $encoded }
    if ($LASTEXITCODE -ne 0) { throw 'The isolated OTP database inspection failed.' }
    return ($json -join '') | ConvertFrom-Json
}

function Set-TestOtpState([string]$action, [string]$email) {
    $encoded = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($email))
    $result = & $php $dbHelper $action $encoded
    if ($LASTEXITCODE -ne 0 -or ($result -join '') -ne 'UPDATED') { throw 'The isolated OTP test state could not be changed.' }
}

function Remove-TestEmail([string]$email) {
    $encoded = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($email))
    & $php $dbHelper 'cleanup' $encoded | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Temporary OTP test data cleanup failed.' }
}

function Get-Control([string]$endpoint) {
    return Invoke-RestMethod -Uri "http://127.0.0.1:$controlPort/$endpoint`?token=$token" -TimeoutSec 3
}

function Get-CapturedOtp {
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        $value = (Get-Control 'otp').otp
        if ($value -match '^\d{6}$') { return [string]$value }
        Start-Sleep -Milliseconds 100
    }
    throw 'The local SMTP test server did not accept the message.'
}

function Register-And-GetVerifyPage($session, [int]$port, [string]$email) {
    $registerPage = Get-Page $session $port '/register'
    $csrf = Get-Csrf $registerPage.Content
    return Post-Page $session $port '/register' @{
        csrf = $csrf; name = 'OTP Integration Test'; email = $email
        password = 'Test-password-2026'; password_confirmation = 'Test-password-2026'
    }
}

try {
    New-Item -ItemType Directory -Path $tempRoot | Out-Null
    foreach ($port in @($noMailPort,$mailPort,$smtpPort,$controlPort)) {
        $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $port)
        try { $listener.Start(); $listener.Stop() } catch { throw "Test port $port is already occupied." }
    }

    $env:APP_ENV = 'test'
    $env:FLYHIGH_OTP_MOCK = '1'
    $env:FLYHIGH_SMTP_URL = ' '
    $env:FLYHIGH_SMTP_FROM = ' '
    $env:FLYHIGH_SMTP_USER = ' '
    $env:FLYHIGH_SMTP_PASSWORD = ' '
    $noMailApp = Start-App $noMailPort (Join-Path $tempRoot 'no-mail')
    Wait-App $noMailPort

    $noMailSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $registerPage = Get-Page $noMailSession $noMailPort '/register'
    $missingCsrf = Post-Page $noMailSession $noMailPort '/register' @{
        name = 'OTP Integration Test'; email = 'csrf-' + [guid]::NewGuid().ToString('N') + '@flyhigh.invalid'
        password = 'Test-password-2026'; password_confirmation = 'Test-password-2026'
    }
    Assert-True ($missingCsrf.StatusCode -eq 403) 'registration rejects a missing CSRF token'

    $missingMailEmail = New-TestEmail 'no-smtp'
    $noMailResult = Post-Page $noMailSession $noMailPort '/register' @{
        csrf = Get-Csrf $registerPage.Content; name = 'OTP Integration Test'; email = $missingMailEmail
        password = 'Test-password-2026'; password_confirmation = 'Test-password-2026'
    }
    $noMailState = Get-DbState $missingMailEmail
    Assert-True ($noMailResult.StatusCode -eq 200 -and $noMailResult.Content.Contains('Chức năng gửi email hiện chưa được cấu hình') `
        -and -not $noMailResult.Content.Contains('name="code"') -and -not $noMailState.user_exists -and -not $noMailState.pending_exists) `
        'missing SMTP fails closed even when OTP mock flag is set; no user or OTP row is created'

    $directVerify = Get-Page $noMailSession $noMailPort '/verify-email'
    Assert-True ($directVerify.BaseResponse.ResponseUri.AbsolutePath -eq '/register') 'direct verification URL without a pending session redirects to registration'
    Stop-Process -Id $noMailApp.Id -Force -ErrorAction SilentlyContinue
    $noMailApp = $null

    $smtp = Start-Process -FilePath $php -ArgumentList @($smtpServerScript, [string]$smtpPort, [string]$controlPort, $token) `
        -WorkingDirectory $repoRoot -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $tempRoot 'smtp.out') -RedirectStandardError (Join-Path $tempRoot 'smtp.err')
    $ready = $false
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        try { if ((Get-Control 'health') -eq 'ok') { $ready = $true; break } } catch { Start-Sleep -Milliseconds 100 }
    }
    if (-not $ready) { throw 'Local SMTP test server did not start.' }

    $env:FLYHIGH_SMTP_URL = "smtp://127.0.0.1:$smtpPort"
    $env:FLYHIGH_SMTP_FROM = 'no-reply@flyhigh.invalid'
    $env:FLYHIGH_SMTP_USER = ''
    $env:FLYHIGH_SMTP_PASSWORD = ''
    $app = Start-App $mailPort (Join-Path $tempRoot 'mail-app')
    Wait-App $mailPort

    $failureEmail = New-TestEmail 'smtp-fail'
    Get-Control 'fail-next' | Out-Null
    $failureSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $failureResult = Register-And-GetVerifyPage $failureSession $mailPort $failureEmail
    $failureState = Get-DbState $failureEmail
    Assert-True ($failureResult.StatusCode -eq 200 -and $failureResult.Content.Contains('Không gửi được email xác minh') `
        -and -not $failureResult.Content.Contains('name="code"') -and -not $failureState.user_exists `
        -and $failureState.pending_exists -and $failureState.otp_expired) `
        'SMTP delivery failure does not report success, expose OTP, or create an account'

    $email = New-TestEmail 'otp-success'
    $session = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $verifyPage = Register-And-GetVerifyPage $session $mailPort $email
    $otp = Get-CapturedOtp
    $state = Get-DbState $email $otp
    Assert-True ($verifyPage.StatusCode -eq 200 -and $verifyPage.Content.Contains('/verify-email') `
        -and $verifyPage.Content.Contains('10 phút') `
        -and -not $verifyPage.Content.Contains($otp) -and -not $state.user_exists -and $state.pending_exists `
        -and $state.pending_password_hashed -and $state.otp_matches -and -not $state.otp_expired) `
        'successful SMTP delivery stores only hashed credentials and does not create an account before verification'

    $deliveryCount = (Get-Control 'count').count
    $verifyCsrf = Get-Csrf $verifyPage.Content
    $cooldown = Post-Page $session $mailPort '/verify-email' @{ csrf = $verifyCsrf; action = 'resend' }
    Assert-True ($cooldown.StatusCode -eq 429 -and $cooldown.Content.Contains('60 giây') `
        -and (Get-Control 'count').count -eq $deliveryCount) 'resend cooldown prevents a second email'

    Set-TestOtpState 'release-cooldown' $email
    Get-Control 'fail-next' | Out-Null
    $failedResend = Post-Page $session $mailPort '/verify-email' @{ csrf = (Get-Csrf $cooldown.Content); action = 'resend' }
    $preservedState = Get-DbState $email $otp
    Assert-True ($failedResend.Content.Contains('Mã trước đó vẫn còn hiệu lực') -and $preservedState.otp_matches `
        -and [int]$preservedState.attempts -eq 0) 'failed resend preserves the previously delivered OTP'

    $wrongOtp = ('{0:D6}' -f (([int]$otp + 1) % 1000000))
    $wrongResult = Post-Page $session $mailPort '/verify-email' @{ csrf = (Get-Csrf $failedResend.Content); code = $wrongOtp }
    $wrongState = Get-DbState $email
    Assert-True ($wrongResult.Content.Contains('Mã xác minh không chính xác') -and [int]$wrongState.attempts -eq 1 `
        -and -not $wrongState.user_exists) 'incorrect OTP is rejected and counted in the database'

    $successResult = Post-Page $session $mailPort '/verify-email' @{ csrf = (Get-Csrf $wrongResult.Content); code = $otp }
    $verifiedState = Get-DbState $email
    Assert-True ($successResult.BaseResponse.ResponseUri.AbsolutePath -eq '/client/dashboard' `
        -and $verifiedState.user_active -and $verifiedState.email_verified -and -not $verifiedState.pending_exists) `
        'correct OTP creates an active verified account once and consumes the registration record'
    $reuseResult = Post-Page $session $mailPort '/verify-email' @{ csrf = 'stale'; code = $otp }
    $reuseState = Get-DbState $email
    Assert-True ($reuseResult.BaseResponse.ResponseUri.AbsolutePath -eq '/register' `
        -and $reuseState.user_active -and -not $reuseState.pending_exists) 'a verified OTP cannot be reused'

    $duplicateSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $duplicateResult = Register-And-GetVerifyPage $duplicateSession $mailPort $email
    Assert-True ($duplicateResult.Content.Contains('Email này đã được đăng ký')) 'an existing email cannot create a duplicate account'

    $loginSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $loginPage = Get-Page $loginSession $mailPort '/login'
    $loginResult = Post-Page $loginSession $mailPort '/login' @{
        csrf = Get-Csrf $loginPage.Content; email = $email; password = 'Test-password-2026'
    }
    $authenticatedPage = Get-Page $loginSession $mailPort '/client/dashboard'
    Assert-True ($loginResult.BaseResponse.ResponseUri.AbsolutePath -eq '/' `
        -and $authenticatedPage.BaseResponse.ResponseUri.AbsolutePath -eq '/client/dashboard') `
        'email/password login still works after OTP registration'

    $limitedEmail = New-TestEmail 'otp-limit'
    $limitedSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $limitedPage = Register-And-GetVerifyPage $limitedSession $mailPort $limitedEmail
    $previousOtp = Get-CapturedOtp
    $initialOtp = $previousOtp
    for ($sendNumber = 2; $sendNumber -le 5; $sendNumber++) {
        Set-TestOtpState 'release-cooldown' $limitedEmail
        $limitedPage = Post-Page $limitedSession $mailPort '/verify-email' @{
            csrf = Get-Csrf $limitedPage.Content; action = 'resend'
        }
        $currentOtp = Get-CapturedOtp
        if (-not $limitedPage.Content.Contains('Mã xác minh mới đã được gửi')) {
            throw 'A local resend did not complete as expected.'
        }
        $previousOtp = $currentOtp
    }
    $currentOtpState = Get-DbState $limitedEmail $previousOtp
    $oldOtpState = Get-DbState $limitedEmail $initialOtp
    Assert-True ($currentOtpState.otp_matches -and -not $oldOtpState.otp_matches) `
        'a successful resend replaces the old OTP only after SMTP delivery'
    Set-TestOtpState 'release-cooldown' $limitedEmail
    $countBeforeLimit = (Get-Control 'count').count
    $sendLimitResult = Post-Page $limitedSession $mailPort '/verify-email' @{
        csrf = Get-Csrf $limitedPage.Content; action = 'resend'
    }
    Assert-True ($sendLimitResult.StatusCode -eq 429 `
        -and $sendLimitResult.Content.Contains('đạt giới hạn gửi mã trong giờ này') `
        -and (Get-Control 'count').count -eq $countBeforeLimit) 'registration OTP sending is limited to five attempts per hour'

    $expiredEmail = New-TestEmail 'otp-expired'
    $expiredSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $expiredPage = Register-And-GetVerifyPage $expiredSession $mailPort $expiredEmail
    $expiredOtp = Get-CapturedOtp
    Set-TestOtpState 'expire' $expiredEmail
    $expiredResult = Post-Page $expiredSession $mailPort '/verify-email' @{ csrf = (Get-Csrf $expiredPage.Content); code = $expiredOtp }
    $expiredState = Get-DbState $expiredEmail
    Assert-True ($expiredResult.Content.Contains('Mã xác minh đã hết hạn') -and -not $expiredState.user_exists) 'expired OTP cannot create an account'

    $lockedEmail = New-TestEmail 'otp-locked'
    $lockedSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $lockedPage = Register-And-GetVerifyPage $lockedSession $mailPort $lockedEmail
    $lockedOtp = Get-CapturedOtp
    $lockedWrong = ('{0:D6}' -f (([int]$lockedOtp + 1) % 1000000))
    for ($attempt = 1; $attempt -le 5; $attempt++) {
        $lockedPage = Post-Page $lockedSession $mailPort '/verify-email' @{ csrf = (Get-Csrf $lockedPage.Content); code = $lockedWrong }
    }
    $lockedState = Get-DbState $lockedEmail $lockedOtp
    $lockedFinal = Post-Page $lockedSession $mailPort '/verify-email' @{ csrf = (Get-Csrf $lockedPage.Content); code = $lockedOtp }
    Assert-True ([int]$lockedState.attempts -eq 5 -and $lockedState.otp_expired -and -not $lockedState.user_exists `
        -and $lockedFinal.Content.Contains('Mã xác minh đã hết hạn')) 'five wrong attempts lock the OTP and block later reuse'

    $logContent = Get-Content -Raw -LiteralPath (Join-Path $tempRoot 'mail-app.err')
    $loggedCode = $false
    foreach ($candidateCode in @($otp, $expiredOtp, $lockedOtp, $initialOtp, $previousOtp)) {
        if ($candidateCode -and $logContent.Contains($candidateCode)) { $loggedCode = $true }
    }
    Assert-True (-not $loggedCode) 'application error log contains no test OTP values'
    Write-Output 'REGISTRATION OTP INTEGRATION COMPLETE'
} finally {
    foreach ($process in @($noMailApp, $app, $smtp)) {
        if ($null -ne $process -and -not $process.HasExited) { Stop-Process -Id $process.Id -Force -ErrorAction SilentlyContinue }
    }
    foreach ($name in $envNames) {
        [Environment]::SetEnvironmentVariable($name, $oldEnvironment[$name], 'Process')
    }
    foreach ($email in $emails) {
        try { Remove-TestEmail $email } catch { Write-Warning 'Temporary OTP test data cleanup failed.' }
    }
    $resolvedTemp = [System.IO.Path]::GetFullPath($tempRoot)
    $systemTemp = [System.IO.Path]::GetFullPath([System.IO.Path]::GetTempPath())
    $insideSystemTemp = $resolvedTemp.StartsWith($systemTemp, [System.StringComparison]::OrdinalIgnoreCase)
    if ($insideSystemTemp -and (Test-Path -LiteralPath $resolvedTemp)) {
        Remove-Item -LiteralPath $resolvedTemp -Recurse -Force
    }
}
