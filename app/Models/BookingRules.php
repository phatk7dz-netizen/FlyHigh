<?php
declare(strict_types=1);

final class BookingRules
{
    public function __construct(
        public readonly int $advanceDays,
        public readonly int $balanceDays,
        public readonly int $depositHours,
        public readonly float $depositPercent
    ) {}

    public static function load(PDO $db): self
    {
        $settings = $db->query("SELECT setting_key, setting_value FROM system_settings
            WHERE setting_key IN ('minimum_booking_advance_days','balance_deadline_days_before_departure','deposit_deadline_hours','deposit_percent')")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        return new self(
            self::boundedInt($settings['minimum_booking_advance_days'] ?? null, 3, 0, 365),
            self::boundedInt($settings['balance_deadline_days_before_departure'] ?? null, 3, 0, 365),
            self::boundedInt($settings['deposit_deadline_hours'] ?? null, 48, 1, 720),
            is_numeric($settings['deposit_percent'] ?? null) ? max(0, min(100, (float) $settings['deposit_percent'])) : 25.0
        );
    }

    private static function boundedInt(?string $value, int $fallback, int $min, int $max): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT);
        return max($min, min($max, $number === false ? $fallback : $number));
    }
}
