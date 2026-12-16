<?php
declare(strict_types=1);

$smtpPort = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
$controlPort = filter_var($argv[2] ?? null, FILTER_VALIDATE_INT);
$token = (string) ($argv[3] ?? '');
if (!$smtpPort || !$controlPort || $token === '') exit(2);

$smtpServer = @stream_socket_server('tcp://127.0.0.1:' . $smtpPort, $errorCode, $errorMessage);
$controlServer = @stream_socket_server('tcp://127.0.0.1:' . $controlPort, $errorCode, $errorMessage);
if (!is_resource($smtpServer) || !is_resource($controlServer)) exit(3);

$capturedOtp = '';
$deliveryCount = 0;
$failNext = false;

while (true) {
    $read = [$smtpServer, $controlServer];
    $write = null;
    $except = null;
    if (@stream_select($read, $write, $except, 1) < 1) continue;

    foreach ($read as $listener) {
        $client = @stream_socket_accept($listener, 0);
        if (!is_resource($client)) continue;
        stream_set_timeout($client, 5);

        if ($listener === $smtpServer) {
            serveSmtp($client, $capturedOtp, $deliveryCount, $failNext);
        } else {
            serveControl($client, $token, $capturedOtp, $deliveryCount, $failNext);
        }
        fclose($client);
    }
}

function serveSmtp($client, string &$capturedOtp, int &$deliveryCount, bool &$failNext): void
{
    fwrite($client, "220 FlyHigh local test SMTP ready\r\n");
    $inData = false;
    $message = '';
    while (($line = fgets($client, 8192)) !== false) {
        if ($inData) {
            if (rtrim($line, "\r\n") === '.') {
                if ($failNext) {
                    $failNext = false;
                    fwrite($client, "451 4.3.0 local test delivery failure\r\n");
                } else {
                    if (preg_match('/(?:Ma xac thuc FlyHigh|Ma xac minh dat lai mat khau FlyHigh):\s*([0-9]{6})/', $message, $matches)) {
                        $capturedOtp = $matches[1];
                        $deliveryCount++;
                        fwrite($client, "250 2.0.0 queued\r\n");
                    } else {
                        fwrite($client, "550 5.6.0 test message did not contain an OTP\r\n");
                    }
                }
                $inData = false;
                $message = '';
            } else {
                if (str_starts_with($line, '..')) $line = substr($line, 1);
                $message .= $line;
            }
            continue;
        }

        $command = strtoupper(trim($line));
        if (str_starts_with($command, 'EHLO ') || str_starts_with($command, 'HELO ')) {
            fwrite($client, "250-FlyHigh-local-test\r\n250 SIZE 1048576\r\n");
        } elseif (str_starts_with($command, 'MAIL FROM:')) {
            fwrite($client, "250 2.1.0 sender accepted\r\n");
        } elseif (str_starts_with($command, 'RCPT TO:')) {
            fwrite($client, "250 2.1.5 recipient accepted\r\n");
        } elseif ($command === 'DATA') {
            $inData = true;
            fwrite($client, "354 end with dot\r\n");
        } elseif ($command === 'QUIT') {
            fwrite($client, "221 bye\r\n");
            return;
        } elseif (str_starts_with($command, 'AUTH ')) {
            fwrite($client, "503 5.5.1 auth is disabled on this local test server\r\n");
        } else {
            fwrite($client, "500 5.5.2 command not recognized\r\n");
        }
    }
}

function serveControl($client, string $token, string &$capturedOtp, int &$deliveryCount, bool &$failNext): void
{
    $requestLine = fgets($client, 2048);
    if (!is_string($requestLine)) return;
    while (($header = fgets($client, 2048)) !== false && rtrim($header, "\r\n") !== '') {}
    $requestParts = explode(' ', trim($requestLine));
    $requestTarget = (string) ($requestParts[1] ?? '');
    $path = (string) (parse_url($requestTarget, PHP_URL_PATH) ?: '');
    parse_str((string) (parse_url($requestTarget, PHP_URL_QUERY) ?: ''), $query);
    if (!hash_equals($token, (string) ($query['token'] ?? ''))) {
        respond($client, 403, 'forbidden');
    } elseif ($path === '/health') {
        respond($client, 200, 'ok');
    } elseif ($path === '/otp') {
        respond($client, 200, json_encode(['otp' => $capturedOtp], JSON_THROW_ON_ERROR), 'application/json');
    } elseif ($path === '/count') {
        respond($client, 200, json_encode(['count' => $deliveryCount], JSON_THROW_ON_ERROR), 'application/json');
    } elseif ($path === '/clear') {
        $capturedOtp = '';
        respond($client, 200, 'ok');
    } elseif ($path === '/fail-next') {
        $failNext = true;
        respond($client, 200, 'ok');
    } else {
        respond($client, 404, 'not found');
    }
}

function respond($client, int $status, string $body, string $contentType = 'text/plain'): void
{
    $reason = match ($status) { 200 => 'OK', 403 => 'Forbidden', 404 => 'Not Found', default => 'Error' };
    fwrite($client, "HTTP/1.1 {$status} {$reason}\r\nContent-Type: {$contentType}\r\n"
        . 'Content-Length: ' . strlen($body) . "\r\nConnection: close\r\n\r\n" . $body);
}
