<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use InvalidArgumentException;

/**
 * Resolves a gateway by config key or by payment method, from
 * config/payment.php. Unknown keys fail loudly — a checkout must never
 * silently fall back to a different provider.
 */
final class PaymentGatewayFactory
{
    /** @throws InvalidArgumentException */
    public function forGateway(string $gateway): PaymentGateway
    {
        $driver = config('payment.gateways.'.$gateway.'.driver');

        if (! is_string($driver) || ! class_exists($driver)) {
            throw new InvalidArgumentException("Payment gateway [{$gateway}] is not configured.");
        }

        $instance = app($driver);
        if (! $instance instanceof PaymentGateway) {
            throw new InvalidArgumentException("Payment gateway driver [{$driver}] does not implement PaymentGateway.");
        }

        return $instance;
    }

    /** @throws InvalidArgumentException */
    public function forMethod(string $method): PaymentGateway
    {
        foreach (array_keys(config('payment.gateways', [])) as $gateway) {
            $instance = $this->forGateway((string) $gateway);
            if ($instance->supportsMethod($method)) {
                return $instance;
            }
        }

        throw new InvalidArgumentException("No payment gateway supports method [{$method}].");
    }
}
