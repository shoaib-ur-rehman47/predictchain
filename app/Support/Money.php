<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Money helpers. Every amount in the system is an integer count of minor
 * units (paisa for PKR). Never store or transmit a float amount.
 */
final class Money
{
    public static function divisor(): int
    {
        return (int) config('predictchain.money.minor_unit_divisor', 100);
    }

    public static function formatMinor(int $minor, ?string $currency = null): string
    {
        $symbol = config('predictchain.currency_symbol', 'Rs');
        $currency ??= (string) config('predictchain.currency', 'PKR');
        $sign = $minor < 0 ? '-' : '';

        return $sign.$symbol.' '.number_format(abs($minor) / self::divisor(), 2);
    }

    /** Percent of a minor-unit amount, rounded half-up to the nearest minor unit. */
    public static function percentOf(int $minor, float $percent): int
    {
        return (int) round($minor * $percent / 100);
    }

    /** Major units (e.g. 1250.50) as a 2-decimal string — for gateway payloads only. */
    public static function toMajorString(int $minor): string
    {
        return number_format($minor / self::divisor(), 2, '.', '');
    }
}
