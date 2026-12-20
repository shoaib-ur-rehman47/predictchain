<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Stripe card payments via the Stripe REST API (no stripe/stripe-php
 * dependency — the HTTP client keeps the integration explicit and
 * version-pinned by the API URL, and every amount is integer minor units).
 *
 * Charge flow: with options['payment_method_id'] the PaymentIntent is
 * created and confirmed server-side; without one it is created
 * unconfirmed and the client secret is returned so the checkout page can
 * confirm it with Stripe.js (result status "requires_action").
 * Webhook verification is Stripe's standard v1 HMAC scheme.
 */
final class StripeGateway implements PaymentGateway
{
    private const API_BASE = 'https://api.stripe.com/v1';

    public function gatewayName(): string
    {
        return 'stripe';
    }

    public function supportsMethod(string $method): bool
    {
        return $method === 'card';
    }

    private function secret(): string
    {
        return (string) config('payment.gateways.stripe.secret');
    }

    private function webhookSecret(): string
    {
        return (string) config('payment.gateways.stripe.webhook_secret');
    }

    public function charge(Order $order, Payment $payment, array $options = []): PaymentResult
    {
        $payload = [
            'amount' => $payment->amount_minor,
            'currency' => strtolower((string) config('predictchain.currency', 'PKR')),
            'description' => 'PredictChain order '.$order->order_number,
            'metadata[order_number]' => $order->order_number,
            'metadata[payment_id]' => (string) $payment->id,
        ];

        if (! empty($options['payment_method_id'])) {
            $payload['payment_method'] = $options['payment_method_id'];
            $payload['confirm'] = 'true';
            $payload['confirmation_method'] = 'automatic';
            if (! empty($options['return_url'])) {
                $payload['return_url'] = $options['return_url'];
            }
        }

        $response = Http::withBasicAuth($this->secret(), '')
            ->asForm()
            ->withHeaders(['Idempotency-Key' => $payment->reference ?? $order->order_number])
            ->post(self::API_BASE.'/payment_intents', $payload);

        if (! $response->successful()) {
            Log::warning('Stripe charge failed', ['order' => $order->order_number, 'body' => $response->body()]);

            return PaymentResult::failed(
                $response->json('error.message') ?? 'Card payment failed.',
                $response->json() ?? [],
            );
        }

        $intent = $response->json();

        return match ($intent['status'] ?? null) {
            'succeeded' => PaymentResult::succeeded($intent['id'], $intent),
            'requires_action', 'requires_confirmation', 'requires_payment_method' => new PaymentResult(
                status: 'requires_action',
                reference: $intent['id'],
                raw: array_merge($intent, ['client_secret' => $intent['client_secret'] ?? null]),
                message: 'Card needs confirmation.',
            ),
            default => PaymentResult::pending($intent['id'], null, $intent),
        };
    }

    public function refund(Payment $payment, int $amountMinor, ?string $reason = null): PaymentResult
    {
        if ($payment->reference === null) {
            return PaymentResult::failed('This payment has no Stripe reference to refund against.');
        }

        $response = Http::withBasicAuth($this->secret(), '')
            ->asForm()
            ->post(self::API_BASE.'/refunds', [
                'payment_intent' => $payment->reference,
                'amount' => $amountMinor,
                'reason' => $reason !== null ? 'requested_by_customer' : null,
                'metadata[order_number]' => (string) $payment->order_id,
            ]);

        if (! $response->successful()) {
            Log::warning('Stripe refund failed', ['payment' => $payment->id, 'body' => $response->body()]);

            return PaymentResult::failed($response->json('error.message') ?? 'Stripe refund failed.', $response->json() ?? []);
        }

        return new PaymentResult('refunded', $response->json('id'), null, $response->json());
    }

    public function verifyWebhook(Request $request): bool
    {
        $secret = $this->webhookSecret();
        if ($secret === '') {
            return false;
        }

        $signatureHeader = $request->header('Stripe-Signature', '');
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);
            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== null) {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === [] || abs(time() - $timestamp) > (int) config('payment.gateways.stripe.webhook_tolerance_seconds', 300)) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    public function parseWebhook(Request $request): array
    {
        $event = $request->json()->all();
        $object = $event['data']['object'] ?? [];

        return [
            'event_id' => $event['id'] ?? null,
            'event_type' => $event['type'] ?? null,
            'reference' => $object['id'] ?? null,
            'order_number' => $object['metadata']['order_number'] ?? null,
            'amount_minor' => (int) ($object['amount'] ?? $object['amount_received'] ?? 0),
            'status' => match ($event['type'] ?? null) {
                'payment_intent.succeeded', 'charge.succeeded' => 'succeeded',
                'payment_intent.payment_failed', 'charge.failed' => 'failed',
                default => 'pending',
            },
            'raw' => $event,
        ];
    }
}
