<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Cash on delivery / cash at counter. No external call exists: the charge
 * is a promise to collect, the payment row stays "pending" until the rider
 * or cashier marks it paid, and a refund is a cash hand-back recorded at
 * the counter (the Refund row is the audit trail).
 */
class CodGateway implements PaymentGateway
{
    public function gatewayName(): string
    {
        return 'cod';
    }

    public function supportsMethod(string $method): bool
    {
        return in_array($method, ['cod', 'cash'], true);
    }

    public function charge(Order $order, Payment $payment, array $options = []): PaymentResult
    {
        return PaymentResult::pending(
            reference: $payment->reference ?? 'COD-'.$order->order_number,
            raw: ['method' => $payment->method->value, 'collect_on' => $order->fulfillment->value],
        );
    }

    public function refund(Payment $payment, int $amountMinor, ?string $reason = null): PaymentResult
    {
        if ($payment->amount_minor < $amountMinor) {
            return PaymentResult::failed('Refund amount exceeds the payment amount.');
        }

        // Cash refunds are handed back at the counter; there is no provider
        // call to make. The caller creates the Refund row.
        return new PaymentResult(
            status: 'refunded',
            reference: $payment->reference,
            raw: ['reason' => $reason, 'amount_minor' => $amountMinor, 'handed_back_as' => 'cash'],
            message: 'Cash refund to be handed back at the counter.',
        );
    }

    public function verifyWebhook(Request $request): bool
    {
        return false; // COD has no webhooks; the controller rejects them.
    }

    public function parseWebhook(Request $request): array
    {
        return ['event_id' => null, 'event_type' => null, 'reference' => null, 'order_number' => null, 'amount_minor' => 0, 'status' => 'failed', 'raw' => []];
    }
}
