<?php

declare(strict_types=1);

if (! function_exists('money')) {
    /**
     * Format integer minor units (paisa) as PKR, e.g. money(125000) => "Rs 1,250.00".
     */
    function money(int $minor, ?string $currency = null): string
    {
        $symbol = $currency ?? (string) config('predictchain.currency_symbol', 'Rs');
        $amount = $minor / 100;

        return $symbol.' '.number_format($amount, 2);
    }
}

if (! function_exists('money_minor')) {
    /** Convert rupees (float) to integer minor units. */
    function money_minor(float $rupees): int
    {
        return (int) round($rupees * 100);
    }
}
