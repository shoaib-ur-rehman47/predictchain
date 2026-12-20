<?php

declare(strict_types=1);
use App\Services\Payments\CashOnDeliveryGateway;
use App\Services\Payments\EasypaisaGateway;
use App\Services\Payments\JazzCashGateway;
use App\Services\Payments\StripeGateway;

return [
    'default_gateway' => env('PAYMENT_DEFAULT_GATEWAY', 'cod'),

    'gateways' => [
        'cod' => [
            'driver' => CashOnDeliveryGateway::class,
            'label' => 'Cash on Delivery',
        ],
        'stripe' => [
            'driver' => StripeGateway::class,
            'key' => env('STRIPE_KEY'),
            'secret' => env('STRIPE_SECRET'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
            // Seconds of clock skew tolerated when verifying webhook signatures.
            'webhook_tolerance_seconds' => (int) env('STRIPE_WEBHOOK_TOLERANCE_SECONDS', 300),
        ],
        'jazzcash' => [
            'driver' => JazzCashGateway::class,
            'mode' => env('JAZZCASH_MODE', 'sandbox'), // sandbox | live
            'merchant_id' => env('JAZZCASH_MERCHANT_ID'),
            'password' => env('JAZZCASH_PASSWORD'),
            'integrity_salt' => env('JAZZCASH_INTEGRITY_SALT'),
            'return_url' => env('JAZZCASH_RETURN_URL'),
            'form_url' => env('JAZZCASH_MODE', 'sandbox') === 'live'
                ? 'https://payments.jazzcash.com.pk/CustomerPortal/transactionmanagement/merchantform/'
                : 'https://sandbox.jazzcash.com.pk/CustomerPortal/transactionmanagement/merchantform/',
        ],
        'easypaisa' => [
            'driver' => EasypaisaGateway::class,
            'mode' => env('EASYPAISA_MODE', 'sandbox'), // sandbox | live
            'store_id' => env('EASYPAISA_STORE_ID'),
            'hash_key' => env('EASYPAISA_HASH_KEY'),
            'return_url' => env('EASYPAISA_RETURN_URL'),
            'base_url' => env('EASYPAISA_MODE', 'sandbox') === 'live'
                ? 'https://easypay.easypaisa.com.pk/easypay-service'
                : 'https://easypaystg.easypaisa.com.pk/easypay-service',
        ],
    ],

    // Methods a customer may pick at checkout (subset of gateways + cash/card at counter).
    'methods' => ['cod', 'card', 'jazzcash', 'easypaisa'],
];
