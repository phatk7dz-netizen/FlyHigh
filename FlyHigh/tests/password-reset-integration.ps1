$repoRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$php = 'D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe'
$dbHelper = Join-Path $PSScriptRoot 'password-reset-db-test.php'
$smtpServerScript = Join-Path $PSScriptRoot 'mock-smtp-server.php'
if (-not (Test-Path -LiteralPath $php)) { throw 'PHP CLI was not found.' }
if (Test-Path -LiteralPath (Join-Path $repoRoot 'FlyHigh\.env')) {
    throw 'The isolated worktree contains FlyHigh/.env; the test runner will not read or override it.'
}

$noMailPort = 18801
$mailPort = 18802
$smtpPort = 18803
$controlPort = 18804
$token = [guid]::NewGuid().ToString('N')
$tempRoot = Join-Path ([System.IO.Path]::GetTempPath()) ('flyhigh-password-reset-test-' + [guid]::NewGuid().ToString('N'))
$sessionRoot = Join-Path $tempRoot 'sessions'
$noMailApp = $null
$app = $null
$smtp = $null
$emails = [System.Collections.Generic.List[string]]::new()
$codes = [System.Collections.Generic.List[string]]::new()
$envNames = @('APP_ENV','FLYHIGH_OTP_MOCK','FLYHIGH_SMTP_URL','FLYHIGH_SMTP_FROM','FLYHIGH_SMTP_USER','FLYHIGH_SMTP_PASSWORD','FLYHIGH_TEST_SESSION_DIR')
$oldEnvironment = @{}
foreach ($name in $envNames) { $oldEnvironment[$name] = [Environment]::GetEnvironmentVariable($name, 'Process') }

function Assert-True([bool]$value, [string]$name) {
    if (-not $value) { throw "FAIL $name" }
    Write-Output "PASS $name"
}

function Start-App([int]$port, [string]$logBase) {
    return Start-Process -FilePath $php `
        -ArgumentList @('-d', "sys_temp_dir=$tempRoot", '-d', "session.save_path=$sessionRoot", '-S', "127.0.0.1:$port", '-t', $repoRoot, (Join-Path $repoRoot 'index.php')) `
        -WorkingDirectory $repoRoot -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput ($logBase + '.out') -RedirectStandardError ($logBase + '.err')
}

function Wait-App([int]$port) {
    for ($attempt = 0; $attempt -lt 40; $attempt++) {
        try { Invoke-WebRequest -Uri "http://127.0.0.1:$port/forgot-password" -UseBasicParsing -TimeoutSec 2 | Out-Null; return }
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
    $email = 'password-reset-' + $prefix + '-' + [guid]::NewGuid().ToString('N') + '@flyhigh.invalid'
    $emails.Add($email)
    return $email
}

function New-TestUser([string]$email, [string]$password, [string]$createAction = 'create') {
    $encoded = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($email))
    $password | & $php $dbHelper $createAction $encoded | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'The isolated password reset test account could not be created.' }
}

function Get-DbState([string]$email, [string]$candidate = '') {
    $encoded = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($email))
    if ($candidate) { $json = $candidate | & $php $dbHelper 'inspect' $encoded }
    else { $json = & $php $dbHelper 'inspect' $encoded }
    if ($LASTEXITCODE -ne 0) { throw 'The isolated password reset database inspection failed.' }
    return ($json -join '') | ConvertFrom-Json
}

function Set-TestState([string]$action, [string]$email, [string]$sessionId = '') {
    $encoded = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($email))
    if ($sessionId) { $result = & $php $dbHelper $action $encoded $sessionId }
    else { $result = & $php $dbHelper $action $encoded }
    if ($LASTEXITCODE -ne 0 -or ($result -join '') -ne 'UPDATED') { throw 'The isolated password reset test state could not be changed.' }
}

function Remove-TestEmail([string]$email) {
    $encoded = [Convert]::ToBase64String([System.Text.Encoding]::UTF8.GetBytes($email))
    & $php $dbHelper 'cleanup' $encoded | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Temporary password reset test data cleanup failed.' }
}

function Get-Control([string]$endpoint) {
    return Invoke-RestMethod -Uri "http://127.0.0.1:$controlPort/$endpoint`?token=$token" -TimeoutSec 3
}

function Get-CapturedOtp {
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        $value = (Get-Control 'otp').otp
        if ($value -match '^\d{6}$') { $codes.Add([string]$value); return [string]$value }
        Start-Sleep -Milliseconds 100
    }
    throw 'The local SMTP test server did not accept the message.'
}

function Clear-CapturedMail { Get-Control 'clear' | Out-Null }
function Get-SessionId($session, [int]$port) {
    $cookie = $session.Cookies.GetCookies([uri]"http://127.0.0.1:$port/")['flyhigh_session']
    if ($null -eq $cookie -or $cookie.Value -notmatch '^[a-zA-Z0-9,-]{16,128}$') { throw 'The test session cookie was unavailable.' }
    return $cookie.Value
}

try {
    New-Item -ItemType Directory -Path $tempRoot | Out-Null
    New-Item -ItemType Directory -Path $sessionRoot | Out-Null
    foreach ($port in @($noMailPort,$mailPort,$smtpPort,$controlPort)) {
        $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $port)
        try { $listener.Start(); $listener.Stop() } catch { throw "Test port $port is already occupied." }
    }

    $env:APP_ENV = 'test'
    $env:FLYHIGH_OTP_MOCK = '1'
    $env:FLYHIGH_TEST_SESSION_DIR = $sessionRoot
    $env:FLYHIGH_SMTP_URL = ' '
    $env:FLYHIGH_SMTP_FROM = ' '
    $env:FLYHIGH_SMTP_USER = ' '
    $env:FLYHIGH_SMTP_PASSWORD = ' '
    $noMailApp = Start-App $noMailPort (Join-Path $tempRoot 'no-mail')
    Wait-App $noMailPort

    $initialPassword = 'Initial-password-2026'
    $missingEmail = New-TestEmail 'no-mail'
    New-TestUser $missingEmail $initialPassword
    $noMailSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $noMailPage = Get-Page $noMailSession $noMailPort '/forgot-password'
    $directReset = Get-Page $noMailSession $noMailPort '/reset-password'
    Assert-True ($directReset.BaseResponse.ResponseUri.AbsolutePath -eq '/forgot-password') 'direct reset URL is blocked without a verified OTP flow'
    $missingResult = Post-Page $noMailSession $noMailPort '/forgot-password' @{
        csrf = Get-Csrf $noMailPage.Content; email = $missingEmail
    }
    $missingState = Get-DbState $missingEmail
    Assert-True ($missingResult.Content.Contains('Chức năng gửi email hiện chưa được cấu hình') `
        -and -not $missingResult.Content.Contains('name="code"') -and -not $missingState.reset_row_exists) `
        'missing SMTP fails closed without creating reset state or displaying an OTP'

    $missingCsrf = Post-Page $noMailSession $noMailPort '/forgot-password' @{ email = $missingEmail }
    Assert-True ($missingCsrf.StatusCode -eq 403) 'forgot password rejects a missing CSRF token'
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

    $failedEmail = New-TestEmail 'smtp-failed'
    New-TestUser $failedEmail $initialPassword
    Get-Control 'fail-next' | Out-Null
    $failedSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $failedPage = Get-Page $failedSession $mailPort '/forgot-password'
    $failedResult = Post-Page $failedSession $mailPort '/forgot-password' @{
        csrf = Get-Csrf $failedPage.Content; email = $failedEmail
    }
    $failedState = Get-DbState $failedEmail
    Assert-True ($failedResult.BaseResponse.ResponseUri.AbsolutePath -eq '/forgot-password/verify' `
        -and $failedResult.Content.Contains('Nếu email thuộc tài khoản đủ điều kiện') `
        -and -not $failedResult.Content.Contains($failedEmail) -and -not $failedResult.Content.Contains('name="otp_debug_code"') `
        -and $failedState.reset_row_exists -and $failedState.otp_expired -and $failedState.otp_used) `
        'SMTP delivery failure is non-enumerating, does not report delivery, and leaves no usable new OTP'

    $unknownSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $unknownPage = Get-Page $unknownSession $mailPort '/forgot-password'
    $unknownEmail = New-TestEmail 'unknown'
    $unknownResult = Post-Page $unknownSession $mailPort '/forgot-password' @{
        csrf = Get-Csrf $unknownPage.Content; email = $unknownEmail
    }
    Assert-True ($unknownResult.BaseResponse.ResponseUri.AbsolutePath -eq '/forgot-password/verify' `
        -and $unknownResult.Content.Contains('Nếu email thuộc tài khoản đủ điều kiện') `
        -and -not $unknownResult.Content.Contains($unknownEmail)) 'unknown and eligible email requests show the same neutral response'

    $unverifiedEmail = New-TestEmail 'unverified'
    New-TestUser $unverifiedEmail $initialPassword 'create-unverified'
    $unverifiedSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $unverifiedPage = Get-Page $unverifiedSession $mailPort '/forgot-password'
    $mailCountBeforeUnverified = (Get-Control 'count').count
    $unverifiedResult = Post-Page $unverifiedSession $mailPort '/forgot-password' @{
        csrf = Get-Csrf $unverifiedPage.Content; email = $unverifiedEmail
    }
    Assert-True ($unverifiedResult.BaseResponse.ResponseUri.AbsolutePath -eq '/forgot-password/verify' `
        -and (Get-Control 'count').count -eq $mailCountBeforeUnverified) `
        'an unverified account receives no reset OTP and gets the same neutral flow'

    $email = New-TestEmail 'success'
    New-TestUser $email $initialPassword
    $session = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $requestPage = Get-Page $session $mailPort '/forgot-password'
    $requestResult = Post-Page $session $mailPort '/forgot-password' @{
        csrf = Get-Csrf $requestPage.Content; email = $email
    }
    $otp = Get-CapturedOtp
    $state = Get-DbState $email $otp
    Assert-True ($requestResult.BaseResponse.ResponseUri.AbsolutePath -eq '/forgot-password/verify' `
        -and -not $requestResult.Content.Contains($email) -and -not $requestResult.Content.Contains($otp) `
        -and $state.user_active -and $state.email_verified -and $state.password_is_hashed `
        -and $state.reset_row_exists -and $state.otp_matches -and -not $state.otp_expired `
        -and -not $state.otp_used -and $requestResult.Content.Contains('data-resend-cooldown') `
        -and $requestResult.Content.Contains('disabled')) 'SMTP mock delivery stores only an OTP hash with expiry and does not expose email or OTP'

    $verifyPage = Get-Page $session $mailPort '/forgot-password/verify'
    $directResetAgain = Get-Page $session $mailPort '/reset-password'
    Assert-True ($directResetAgain.BaseResponse.ResponseUri.AbsolutePath -eq '/forgot-password' `
        -and -not $directResetAgain.Content.Contains('name="password_confirmation"')) 'reset form remains blocked until OTP verification'

    $countBeforeCooldown = (Get-Control 'count').count
    $cooldownResult = Post-Page $session $mailPort '/forgot-password/verify' @{
        csrf = Get-Csrf $verifyPage.Content; action = 'resend'
    }
    Assert-True ($cooldownResult.StatusCode -eq 429 -and $cooldownResult.Content.Contains('60 giây') `
        -and (Get-Control 'count').count -eq $countBeforeCooldown) 'resend cooldown is enforced by the backend'

    $sessionId = Get-SessionId $session $mailPort
    Set-TestState 'release-session-cooldown' $email $sessionId
    Clear-CapturedMail
    Get-Control 'fail-next' | Out-Null
    $failedResend = Post-Page $session $mailPort '/forgot-password/verify' @{
        csrf = Get-Csrf $cooldownResult.Content; action = 'resend'
    }
    $preserved = Get-DbState $email $otp
    Assert-True ($preserved.otp_matches -and -not $preserved.otp_used -and (Get-Control 'count').count -eq $countBeforeCooldown) `
        'failed resend preserves the previously delivered OTP'

    Set-TestState 'release-session-cooldown' $email $sessionId
    Clear-CapturedMail
    $resent = Post-Page $session $mailPort '/forgot-password/verify' @{
        csrf = Get-Csrf $failedResend.Content; action = 'resend'
    }
    $newOtp = Get-CapturedOtp
    $oldState = Get-DbState $email $otp
    $newState = Get-DbState $email $newOtp
    Assert-True ($resent.Content.Contains('Nếu mã được phát hành') -and -not $oldState.otp_matches `
        -and $newState.otp_matches) 'successful resend replaces the previous OTP only after delivery'

    $wrongCode = '{0:D6}' -f (([int]$newOtp + 1) % 1000000)
    $wrongResult = Post-Page $session $mailPort '/forgot-password/verify' @{
        csrf = Get-Csrf $resent.Content; code = $wrongCode
    }
    $wrongState = Get-DbState $email
    Assert-True ($wrongResult.Content.Contains('Mã không chính xác') -and [int]$wrongState.attempts -eq 1) `
        'incorrect OTP is rejected and counted'

    $resetResult = Post-Page $session $mailPort '/forgot-password/verify' @{
        csrf = Get-Csrf $wrongResult.Content; code = $newOtp
    }
    $resetPage = Get-Page $session $mailPort '/reset-password'
    $verifiedState = Get-DbState $email
    Assert-True ($resetResult.BaseResponse.ResponseUri.AbsolutePath -eq '/reset-password' `
        -and $resetPage.Content.Contains('name="password_confirmation"') `
        -and -not $resetPage.Content.Contains($newOtp) -and $verifiedState.otp_used `
        -and $verifiedState.reset_token_stored_as_hash -and $verifiedState.reset_session_hash_stored) `
        'valid OTP is consumed once and issues a session-bound reset token stored only as hashes in MySQL'

    $reusedOtpPage = Get-Page $session $mailPort '/forgot-password/verify'
    $resetPageAfterOtpReplay = Get-Page $session $mailPort '/reset-password'
    Assert-True ($reusedOtpPage.BaseResponse.ResponseUri.AbsolutePath -eq '/forgot-password' `
        -and $resetPageAfterOtpReplay.BaseResponse.ResponseUri.AbsolutePath -eq '/reset-password') `
        'the OTP cannot be replayed after verification while the issued reset token remains valid'

    $otherSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $otherDirect = Get-Page $otherSession $mailPort '/reset-password'
    Assert-True ($otherDirect.BaseResponse.ResponseUri.AbsolutePath -eq '/forgot-password') `
        'a separate session cannot access another session reset form'

    $mismatch = Post-Page $session $mailPort '/reset-password' @{
        csrf = Get-Csrf $resetPage.Content; password = 'Changed-password-2026'; password_confirmation = 'Different-password-2026'
    }
    Assert-True ($mismatch.Content.Contains('Mật khẩu xác nhận không khớp')) 'password confirmation mismatch is rejected'

    $shortPassword = Post-Page $session $mailPort '/reset-password' @{
        csrf = Get-Csrf $mismatch.Content; password = 'short'; password_confirmation = 'short'
    }
    Assert-True ($shortPassword.Content.Contains('ít nhất 8 ký tự')) 'password policy is enforced on the backend'

    $newPassword = 'Changed-password-2026'
    $complete = Post-Page $session $mailPort '/reset-password' @{
        csrf = Get-Csrf $shortPassword.Content; password = $newPassword; password_confirmation = $newPassword
    }
    $finalState = Get-DbState $email $newPassword
    Assert-True ($complete.BaseResponse.ResponseUri.AbsolutePath -eq '/login' -and $finalState.password_matches `
        -and $finalState.password_is_hashed -and $finalState.reset_completed `
        -and -not $finalState.reset_token_stored_as_hash) 'password is updated as a hash and reset token is consumed'

    $replayReset = Post-Page $session $mailPort '/reset-password' @{
        csrf = Get-Csrf $shortPassword.Content; password = 'Another-password-2026'; password_confirmation = 'Another-password-2026'
    }
    Assert-True ($replayReset.BaseResponse.ResponseUri.AbsolutePath -eq '/forgot-password' `
        -and (Get-DbState $email $newPassword).password_matches) 'the reset token cannot be reused after password update'

    $oldPasswordSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $oldLoginPage = Get-Page $oldPasswordSession $mailPort '/login'
    $oldPasswordLogin = Post-Page $oldPasswordSession $mailPort '/login' @{
        csrf = Get-Csrf $oldLoginPage.Content; email = $email; password = $initialPassword
    }
    Assert-True ($oldPasswordLogin.BaseResponse.ResponseUri.AbsolutePath -eq '/login') 'the previous password no longer authenticates after reset'

    $loginPage = Get-Page $session $mailPort '/login'
    $loginResult = Post-Page $session $mailPort '/login' @{
        csrf = Get-Csrf $loginPage.Content; email = $email; password = $newPassword
    }
    Assert-True ($loginResult.BaseResponse.ResponseUri.AbsolutePath -eq '/' `
        -and (Get-Page $session $mailPort '/client/dashboard').StatusCode -eq 200) `
        'login succeeds with the new password after reset'

    $expiryEmail = New-TestEmail 'expired'
    New-TestUser $expiryEmail $initialPassword
    $expirySession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $expiryPage = Get-Page $expirySession $mailPort '/forgot-password'
    Post-Page $expirySession $mailPort '/forgot-password' @{ csrf = Get-Csrf $expiryPage.Content; email = $expiryEmail } | Out-Null
    $expiredOtp = Get-CapturedOtp
    Set-TestState 'expire-otp' $expiryEmail
    $expiredVerifyPage = Get-Page $expirySession $mailPort '/forgot-password/verify'
    $expiredResult = Post-Page $expirySession $mailPort '/forgot-password/verify' @{
        csrf = Get-Csrf $expiredVerifyPage.Content; code = $expiredOtp
    }
    Assert-True ($expiredResult.Content.Contains('Mã không chính xác, đã hết hạn') `
        -and -not (Get-DbState $expiryEmail).reset_token_stored_as_hash) 'expired OTP cannot issue a reset token'

    $tokenExpiryEmail = New-TestEmail 'token-expiry'
    New-TestUser $tokenExpiryEmail $initialPassword
    $tokenExpirySession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $tokenExpiryRequest = Get-Page $tokenExpirySession $mailPort '/forgot-password'
    Post-Page $tokenExpirySession $mailPort '/forgot-password' @{
        csrf = Get-Csrf $tokenExpiryRequest.Content; email = $tokenExpiryEmail
    } | Out-Null
    $tokenExpiryOtp = Get-CapturedOtp
    $tokenExpiryVerify = Get-Page $tokenExpirySession $mailPort '/forgot-password/verify'
    $tokenIssued = Post-Page $tokenExpirySession $mailPort '/forgot-password/verify' @{
        csrf = Get-Csrf $tokenExpiryVerify.Content; code = $tokenExpiryOtp
    }
    Set-TestState 'expire-reset' $tokenExpiryEmail
    $expiredTokenPage = Get-Page $tokenExpirySession $mailPort '/reset-password'
    Assert-True ($tokenIssued.BaseResponse.ResponseUri.AbsolutePath -eq '/reset-password' `
        -and $expiredTokenPage.BaseResponse.ResponseUri.AbsolutePath -eq '/forgot-password' `
        -and (Get-DbState $tokenExpiryEmail).reset_expired) 'expired reset tokens cannot open the new-password form'

    $lockedEmail = New-TestEmail 'locked'
    New-TestUser $lockedEmail $initialPassword
    $lockedSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $lockedPage = Get-Page $lockedSession $mailPort '/forgot-password'
    Post-Page $lockedSession $mailPort '/forgot-password' @{ csrf = Get-Csrf $lockedPage.Content; email = $lockedEmail } | Out-Null
    $lockedOtp = Get-CapturedOtp
    $lockedWrong = '{0:D6}' -f (([int]$lockedOtp + 1) % 1000000)
    $attemptPage = Get-Page $lockedSession $mailPort '/forgot-password/verify'
    for ($attempt = 1; $attempt -le 5; $attempt++) {
        $attemptPage = Post-Page $lockedSession $mailPort '/forgot-password/verify' @{
            csrf = Get-Csrf $attemptPage.Content; code = $lockedWrong
        }
    }
    $lockedState = Get-DbState $lockedEmail $lockedOtp
    Assert-True ([int]$lockedState.attempts -eq 5 -and $lockedState.otp_used `
        -and -not $lockedState.reset_token_stored_as_hash) 'five wrong attempts lock and consume the OTP'

    $limitEmail = New-TestEmail 'limit'
    New-TestUser $limitEmail $initialPassword
    $limitSession = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $limitPage = Get-Page $limitSession $mailPort '/forgot-password'
    Post-Page $limitSession $mailPort '/forgot-password' @{ csrf = Get-Csrf $limitPage.Content; email = $limitEmail } | Out-Null
    Get-CapturedOtp | Out-Null
    $limitSessionId = Get-SessionId $limitSession $mailPort
    $limitVerifyPage = Get-Page $limitSession $mailPort '/forgot-password/verify'
    for ($sendNumber = 2; $sendNumber -le 5; $sendNumber++) {
        Set-TestState 'release-session-cooldown' $limitEmail $limitSessionId
        Clear-CapturedMail
        $limitVerifyPage = Post-Page $limitSession $mailPort '/forgot-password/verify' @{
            csrf = Get-Csrf $limitVerifyPage.Content; action = 'resend'
        }
        Get-CapturedOtp | Out-Null
    }
    $countBeforeLimit = (Get-Control 'count').count
    Set-TestState 'release-session-cooldown' $limitEmail $limitSessionId
    $limitResult = Post-Page $limitSession $mailPort '/forgot-password/verify' @{
        csrf = Get-Csrf $limitVerifyPage.Content; action = 'resend'
    }
    Assert-True ($limitResult.StatusCode -eq 429 -and (Get-Control 'count').count -eq $countBeforeLimit) `
        'password reset mail sends are limited to five per hour'

    $appLog = Get-Content -Raw -LiteralPath (Join-Path $tempRoot 'mail-app.err')
    $loggedCode = $false
    foreach ($candidateCode in $codes) { if ($appLog.Contains($candidateCode)) { $loggedCode = $true } }
    Assert-True (-not $loggedCode) 'application error log contains no OTP values'
    Write-Output 'PASSWORD RESET OTP INTEGRATION COMPLETE'
} finally {
    foreach ($process in @($noMailApp, $app, $smtp)) {
        if ($null -ne $process -and -not $process.HasExited) { Stop-Process -Id $process.Id -Force -ErrorAction SilentlyContinue }
    }
    foreach ($name in $envNames) {
        [Environment]::SetEnvironmentVariable($name, $oldEnvironment[$name], 'Process')
    }
    foreach ($email in $emails) {
        try { Remove-TestEmail $email } catch { Write-Warning 'Temporary password reset test data cleanup failed.' }
    }
    $resolvedTemp = [System.IO.Path]::GetFullPath($tempRoot)
    $systemTemp = [System.IO.Path]::GetFullPath([System.IO.Path]::GetTempPath())
    $insideSystemTemp = $resolvedTemp.StartsWith($systemTemp, [System.StringComparison]::OrdinalIgnoreCase)
    if ($insideSystemTemp -and (Test-Path -LiteralPath $resolvedTemp)) {
        Remove-Item -LiteralPath $resolvedTemp -Recurse -Force
    }
}
