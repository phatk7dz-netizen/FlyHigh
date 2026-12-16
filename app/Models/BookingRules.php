<?php
declare(strict_types=1);

const BOOKING_DEPOSIT_PERCENT = 25;

function booking_deposit_cents(int $totalCents): int
{
    return intdiv($totalCents * BOOKING_DEPOSIT_PERCENT + 99, 100);
}

function booking_rules_load(PDO $db): array
{
    $settings = $db->query("SELECT setting_key, setting_value FROM system_settings
        WHERE setting_key IN ('minimum_booking_advance_days','balance_deadline_days_before_departure','deposit_deadline_hours')")
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    return [
        'advance_days' => booking_rules_bounded_int($settings['minimum_booking_advance_days'] ?? null, 3, 0, 365),
        'balance_days' => booking_rules_bounded_int($settings['balance_deadline_days_before_departure'] ?? null, 3, 0, 365),
        'deposit_hours' => booking_rules_bounded_int($settings['deposit_deadline_hours'] ?? null, 48, 1, 720),
    ];
}

function booking_rules_bounded_int(?string $value, int $fallback, int $min, int $max): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT);
    if ($number === false) {
        $number = $fallback;
    }
    return max($min, min($max, $number));
}
