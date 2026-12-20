<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\OrderStateMachine;
use App\Services\Payments\PaymentGatewayFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * POST /webhooks/payments/{stripe|jazzcash|easypaisa}
 *
 * 1. Resolve the gateway and verify its signature BEFORE reading the body.
 * 2. Deduplicate by provider event id (24h cache) — providers retry.
 * 3. Find our Payment by the gateway reference, apply the outcome once,
 *    and move the order through the state machine (pending_payment ->
 *    received on success). Unknown references are logged and acked with
 *    200 so the provider stops retrying a payment we cannot match.
 * JazzCash posts form data to the same route; Stripe/Easypaisa post JSON.
 */
final class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly PaymentGatewayFactory $gateways,
        private readonly OrderStateMachine $stateMachine,
    ) {}

    public function handle(string $gatewayName, Request $request): JsonResponse
    {
        try {
            $gateway = $this->gateways->forGateway($gatewayName);
        } catch (\InvalidArgumentException) {
            return response()->json(['message' => 'Unknown gateway.'], 404);
        }

        if (! $gateway->verifyWebhook($request)) {
            Log::warning('Payment webhook signature failed', ['gateway' => $gatewayName]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $parsed = $gateway->parseWebhook($request);
        $eventId = $parsed['event_id'] ?? null;
        if ($eventId !== null) {
            $dedupKey = 'webhook:'.$gatewayName.':'.md5((string) $eventId);
            if (! Cache::add($dedupKey, true, 86400)) {
                return response()->json(['message' => 'Already processed.']);
            }
        }

        $payment = $parsed['reference'] !== null
            ? Payment::query()->where('reference', $parsed['reference'])->first()
            : null;

        if ($payment === null && ! empty($parsed['order_number'])) {
            $payment = Payment::query()
                ->whereHas('order', fn ($q) => $q->where('order_number', $parsed['order_number']))
                ->latest()
                ->first();
        }

        if ($payment === null) {
            Log::warning('Payment webhook for unknown reference', ['gateway' => $gatewayName, 'parsed' => $parsed]);

            return response()->json(['message' => 'Payment not found, acknowledged.']);
        }

        // Idempotent: a payment already in its final state is not re-applied.
        if (in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true)) {
            return response()->json(['message' => 'Already applied.']);
        }

        $payment->update(['gateway_response' => array_merge($payment->gateway_response ?? [], ['webhook' => $parsed['raw']])]);

        if ($parsed['status'] === 'succeeded') {
            $payment->update(['status' => PaymentStatus::Paid]);
            $order = $payment->order;
            if ($order->status === OrderStatus::PendingPayment) {
                $this->stateMachine->transition($order->fresh(), OrderStatus::Received, null, 'Payment confirmed by '.$gatewayName.'.');
            }
        } elseif ($parsed['status'] === 'failed') {
            $payment->update(['status' => PaymentStatus::Failed]);
        }

        return response()->json(['message' => 'OK']);
    }
}
