<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PaymentResult;
use Illuminate\Http\Request;

/**
 * Every payment provider implements this contract so gateways are
 * swappable from config/payment.php without touching checkout, POS or
 * the webhook controller. All money is integer minor units (paisa).
 */
interface PaymentGateway
{
    /** Config key, e.g. "stripe", "jazzcash", "easypaisa", "cod". */
    public function gatewayName(): string;

    /** Whether this gateway handles the given payment method value (cod, card, jazzcash, easypaisa, cash). */
    public function supportsMethod(string $method): bool;

    /**
     * Charge an order. $payment is the pending Payment row (amount and
     * reference already set by the caller). For redirect gateways
     * (JazzCash / Easypaisa) the result carries the redirect URL and the
     * form fields the browser must POST; for Stripe it carries the
     * PaymentIntent client secret when the card still needs confirming.
     *
     * @param  array<string, mixed>  $options  e.g. ['payment_method_id' => 'pm_…'] for Stripe.
     */
    public function charge(Order $order, Payment $payment, array $options = []): PaymentResult;

    /** Refund part or all of a paid payment. $amountMinor must be <= paid amount. */
    public function refund(Payment $payment, int $amountMinor, ?string $reason = null): PaymentResult;

    /** Verify the provider's signature on an incoming webhook request. Never trust the body before this passes. */
    public function verifyWebhook(Request $request): bool;

    /**
     * Normalised webhook payload. Keys: event_id, event_type, reference
     * (our Payment reference), order_number, amount_minor, status
     * ('succeeded' | 'failed' | 'pending'), raw (decoded provider body).
     *
     * @return array<string, mixed>
     */
    public function parseWebhook(Request $request): array;
}
