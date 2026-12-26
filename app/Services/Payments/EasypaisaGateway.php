<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Easypaisa — initiate-transaction API flow.
 *
 * 1. Get a short-lived auth token (POST {base}/api/v1/token) with the
 *    store id and an HMAC-SHA256 of the store id under the hash key.
 * 2. Initiate the transaction (POST {base}/api/v1/initiate-transaction)
 *    with the token as Bearer auth. The response carries a payment URL
 *    the customer is redirected to.
 * 3. Easypaisa POSTs the result to the configured return URL; the
 *    callback carries X-Easypaisa-Signature, an HMAC-SHA256 of the raw
 *    body under the hash key, verified in verifyWebhook().
 *
 * Amounts: Easypaisa expects PKR major units with 2 decimals, so the
 * integer minor amount is converted only at the API boundary.
 * Base URL and mode come from config/payment.php
 * (EASYPAISA_MODE=sandbox|live). Confirm the token endpoint and the
 * signature header name against the Easypaisa merchant docs for your
 * account before going live — see docs/slice-3-pos-sales-kitchen.md.
 */
final class EasypaisaGateway implements PaymentGateway
{
    public function gatewayName(): string
    {
        return 'easypaisa';
    }

    public function supportsMethod(string $method): bool
    {
        return $method === 'easypaisa';
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return config('payment.gateways.easypaisa.'.$key, $default);
    }

    private function baseUrl(): string
    {
        return rtrim((string) $this->config('base_url'), '/');
    }

    private function storeId(): string
    {
        return (string) $this->config('store_id');
    }

    private function hashKey(): string
    {
        return (string) $this->config('hash_key');
    }

    /** @return array{token: ?string, raw: array} */
    private function fetchToken(): array
    {
        try {
            $response = Http::timeout(10)->asJson()->post($this->baseUrl().'/api/v1/token', [
                'storeId' => $this->storeId(),
                'hash' => hash_hmac('sha256', $this->storeId(), $this->hashKey()),
            ]);
        } catch (ConnectionException $e) {
            Log::warning('Easypaisa token fetch unreachable', ['error' => $e->getMessage()]);

            return ['token' => null, 'raw' => ['error' => 'connection_failed']];
        }

        if (! $response->successful()) {
            Log::warning('Easypaisa token fetch failed', ['body' => $response->body()]);

            return ['token' => null, 'raw' => $response->json() ?? []];
        }

        return ['token' => $response->json('authToken') ?? $response->json('token'), 'raw' => $response->json()];
    }

    public function charge(Order $order, Payment $payment, array $options = []): PaymentResult
    {
        $token = $this->fetchToken();
        if ($token['token'] === null) {
            return PaymentResult::failed('Could not start the Easypaisa payment. Please try another method.', $token['raw']);
        }

        $reference = $payment->reference ?? 'EP-'.$order->order_number;
        try {
            $response = Http::timeout(10)->withToken($token['token'])->asJson()->post(
                $this->baseUrl().'/api/v1/initiate-transaction',
                [
                    'storeId' => $this->storeId(),
                    'transactionAmount' => Money::toMajorString($payment->amount_minor),
                    'transactionType' => 'MA',
                    'transactionReferenceNumber' => $reference,
                    'expiryDateTime' => now(config('predictchain.timezone'))->addMinutes(30)->toIso8601String(),
                    'msisdn' => $order->customer_phone,
                    'returnUrl' => (string) $this->config('return_url'),
                ],
            );
        } catch (ConnectionException $e) {
            Log::warning('Easypaisa initiate unreachable', ['order' => $order->order_number, 'error' => $e->getMessage()]);

            return PaymentResult::failed('Easypaisa is unreachable right now. Please try another method.', ['error' => 'connection_failed']);
        }

        if (! $response->successful()) {
            Log::warning('Easypaisa initiate failed', ['order' => $order->order_number, 'body' => $response->body()]);

            return PaymentResult::failed('Easypaisa could not start the payment.', $response->json() ?? []);
        }

        $body = $response->json();
        $paymentUrl = $body['paymentUrl'] ?? $body['redirectUrl'] ?? null;

        return PaymentResult::pending(
            reference: $reference,
            redirectUrl: $paymentUrl,
            raw: $body,
        );
    }

    public function refund(Payment $payment, int $amountMinor, ?string $reason = null): PaymentResult
    {
        // Easypaisa refunds are processed from the merchant portal.
        Log::info('Easypaisa refund requested via portal', ['payment' => $payment->id, 'amount_minor' => $amountMinor]);

        return new PaymentResult(
            status: 'pending',
            reference: $payment->reference,
            raw: ['amount_minor' => $amountMinor, 'reason' => $reason],
            message: 'Refund must be completed in the Easypaisa merchant portal, then marked refunded here.',
        );
    }

    public function verifyWebhook(Request $request): bool
    {
        $signature = $request->header('X-Easypaisa-Signature', '');
        $key = $this->hashKey();
        if ($signature === '' || $key === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $key);

        return hash_equals($expected, $signature);
    }

    public function parseWebhook(Request $request): array
    {
        $data = $request->json()->all() ?: $request->all();

        return [
            'event_id' => $data['transactionId'] ?? $data['transactionReferenceNumber'] ?? null,
            'event_type' => 'easypaisa.callback',
            'reference' => $data['transactionReferenceNumber'] ?? null,
            'order_number' => $data['orderNumber'] ?? $data['billReference'] ?? null,
            'amount_minor' => isset($data['transactionAmount'])
                ? (int) round((float) $data['transactionAmount'] * 100)
                : 0,
            'status' => in_array(strtoupper((string) ($data['responseCode'] ?? $data['status'] ?? '')), ['000', 'SUCCESS', 'PAID'], true)
                ? 'succeeded'
                : 'failed',
            'raw' => $data,
        ];
    }
}
