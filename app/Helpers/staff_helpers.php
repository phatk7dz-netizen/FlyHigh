<?php
declare(strict_types=1);

function staff_status_label(?string $status): string
{
    $value = strtolower(trim((string) $status));
    $labels = [
        'pending' => 'Đang chờ xử lý',
        'pending_confirmation' => 'Chờ xác nhận',
        'pending_admin' => 'Chờ quản trị viên duyệt',
        'confirmed' => 'Đã xác nhận',
        'cancelled' => 'Đã hủy',
        'canceled' => 'Đã hủy',
        'rejected' => 'Đã từ chối',
        'approved' => 'Đã duyệt',
        'completed' => 'Hoàn tất',
        'open' => 'Đang mở',
        'processing' => 'Đang xử lý',
        'resolved' => 'Đã xử lý',
        'dismissed' => 'Đã đóng',
        'hidden' => 'Đã ẩn',
        'visible' => 'Đang hiển thị',
        'verified' => 'Đã xác minh',
        'failed' => 'Thất bại',
        'unpaid' => 'Chưa thanh toán',
        'partially_paid' => 'Thanh toán một phần',
        'partial' => 'Thanh toán một phần',
        'paid' => 'Đã thanh toán',
        'refunded' => 'Đã hoàn tiền',
        'non_refundable' => 'Không được hoàn tiền',
    ];

    return $labels[$value] ?? ($value === '' ? 'Chưa cập nhật' : ucfirst(str_replace('_', ' ', $value)));
}

function staff_booking_status_label(?string $status): string
{
    if (in_array(strtolower(trim((string) $status)), ['pending', 'pending_confirmation'], true)) return 'Chờ xác nhận';
    return staff_status_label($status);
}

function staff_payment_status_label(?string $status): string
{
    $value = strtolower(trim((string) $status));
    $labels = [
        'pending' => 'Đang chờ đối soát',
        'unpaid' => 'Chưa thanh toán',
        'partially_paid' => 'Thanh toán một phần',
        'partial' => 'Thanh toán một phần',
        'paid' => 'Đã thanh toán',
        'refunded' => 'Đã hoàn tiền',
        'failed' => 'Thất bại',
        'rejected' => 'Từ chối',
        'processing' => 'Đang xử lý',
        'verified' => 'Đã xác nhận',
    ];

    return $labels[$value] ?? staff_status_label($status);
}

function staff_status_class(?string $status): string
{
    $value = strtolower(trim((string) $status));
    return preg_replace('/[^a-z0-9_-]/', '-', $value) ?: 'unknown';
}

function staff_money(mixed $amount): string
{
    return number_format((float) $amount, 0, ',', '.') . ' ₫';
}

function staff_datetime(mixed $value, bool $dateOnly = false): string
{
    if ($value === null || $value === '') return '—';
    $timestamp = strtotime((string) $value);
    if ($timestamp === false) return '—';
    return date($dateOnly ? 'd/m/Y' : 'd/m/Y H:i', $timestamp);
}
