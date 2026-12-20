<?php

declare(strict_types=1);

return [
    /*
    | Brand name. The shipped brand is PredictChain (formerly PredictChain);
    | it is renamed here, never in code. PREDICTCHAIN_* env keys and the
    | config('predictchain.*') namespace are kept as-is for compatibility.
    */
    'name' => env('PREDICTCHAIN_NAME', 'PredictChain'),
    'previous_name' => 'PredictChain',

    'currency' => env('PREDICTCHAIN_CURRENCY', 'PKR'),
    'currency_symbol' => env('PREDICTCHAIN_CURRENCY_SYMBOL', 'Rs'),
    'timezone' => env('PREDICTCHAIN_TIMEZONE', 'Asia/Karachi'),
    'default_branch_id' => (int) env('PREDICTCHAIN_DEFAULT_BRANCH_ID', 1),

    // Money is stored everywhere as integer minor units (paisa for PKR).
    'money' => [
        'minor_unit_divisor' => 100,
        'decimals' => 2,
    ],

    // Default tax (percent) and service charge (percent), overridable per branch / admin settings.
    'tax_percent' => (float) env('PREDICTCHAIN_TAX_PERCENT', 16.0),
    'service_charge_percent' => (float) env('PREDICTCHAIN_SERVICE_CHARGE_PERCENT', 0.0),

    // Delivery defaults, overridable per delivery zone.
    'delivery' => [
        'default_fee_minor' => (int) env('PREDICTCHAIN_DELIVERY_FEE_MINOR', 15000),
        'default_minimum_order_minor' => (int) env('PREDICTCHAIN_DELIVERY_MINIMUM_MINOR', 50000),
        'free_above_minor' => (int) env('PREDICTCHAIN_FREE_DELIVERY_ABOVE_MINOR', 0),
    ],

    // Salesperson discount limit (percent) before a manager PIN is required.
    'max_discount_percent_without_pin' => (float) env('PREDICTCHAIN_MAX_DISCOUNT_NO_PIN', 10.0),

    // Cancellation is only allowed before this order status is reached.
    'cancellable_before' => 'preparing',

    'locales' => ['en', 'ur'],
    'default_locale' => 'en',
];
