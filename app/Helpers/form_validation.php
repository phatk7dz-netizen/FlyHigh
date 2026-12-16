<?php
declare(strict_types=1);

final class FormInputException extends DomainException
{
    public string $field;

    public function __construct(string $field, string $message)
    {
        parent::__construct($message);
        $this->field = $field;
    }
}

function form_remember_errors(array $errors): void
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $values = [];
    $context = [];
    $remaining = 64000;
    foreach (array_slice($_POST, 0, 40, true) as $field => $value) {
        if (!is_string($value) || !is_string($field)) continue;
        if (in_array($field, ['id', 'request_id', 'decision'], true)) {
            $context[$field] = $value;
        } elseif (!preg_match('/password|otp|secret|token|^_|nonce|signature|quote/i', $field)
            && strlen($value) <= $remaining) {
            $values[$field] = $value;
            $remaining -= strlen($value);
        }
    }
    $_SESSION['_form_validation'] = ['action' => $path, 'context' => $context, 'errors' => $errors, 'values' => $values];
}

function form_error(string $field, string $message): void
{
    form_remember_errors([$field => $message]);
    flash('error', $message);
}

function form_old(string $field, string $action, string $fallback = ''): string
{
    $state = $_SESSION['_form_validation'] ?? [];
    return ($state['action'] ?? '') === base_url($action) ? ($state['values'][$field] ?? $fallback) : $fallback;
}

function form_field_error(string $field, string $action): string
{
    $state = $_SESSION['_form_validation'] ?? [];
    $message = ($state['action'] ?? '') === base_url($action) ? ($state['errors'][$field] ?? '') : '';
    return $message === '' ? '' : '<span class="form-field-error" data-field-error="' . e($field) . '">' . e($message) . '</span>';
}

function form_validation_payload(): string
{
    $state = $_SESSION['_form_validation'] ?? [];
    unset($_SESSION['_form_validation']);
    return json_encode($state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
}

function valid_person_name(string $name): bool
{
    return text_fits($name, 100) && preg_match('/\A(?=.{2,}\z)\p{L}[\p{L}\p{M}]*(?:[ \-]+\p{L}[\p{L}\p{M}]*)*\z/u', $name) === 1;
}

function verify_scalar_form(): void
{
    foreach ($_POST as $value) {
        if (!is_string($value)) {
            http_response_code(422);
            $message = 'Biểu mẫu chứa dữ liệu không đúng định dạng.';
            if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
            } else {
                header('Content-Type: text/plain; charset=utf-8');
                echo $message;
            }
            exit;
        }
    }
}
