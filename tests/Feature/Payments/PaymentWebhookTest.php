<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;

describe('payment webhooks', function (): void {
    it('rejects a Stripe webhook with a bad signature', function (): void {
        config(['payment.gateways.stripe.webhook_secret' => 'whsec_test']);

        $this->postJson('/webhooks/payments/stripe', ['id' => 'evt_1', 'type' => 'payment_intent.succeeded'])
            ->assertUnauthorized();
    });

    it('applies a valid Stripe webhook once and moves the order to received', function (): void {
        config(['payment.gateways.stripe.webhook_secret' => 'whsec_test']);
        $order = makeOrder(['status' => 'pending_payment', 'total_minor' => 212200]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'method' => 'card',
            'gateway' => 'stripe',
            'reference' => 'pi_test_123',
            'status' => 'pending',
            'amount_minor' => 212200,
            'currency' => 'PKR',
        ]);

        $payload = json_encode([
            'id' => 'evt_test_1',
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => [
                'id' => 'pi_test_123',
                'amount' => 212200,
                'metadata' => ['order_number' => $order->order_number],
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        // Real signed request with the JSON body the signature covers.
        $this->call('POST', '/webhooks/payments/stripe', [], [], [], [
            'HTTP_Stripe-Signature' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        expect($payment->fresh()->status)->toBe(PaymentStatus::Paid);
        expect($order->fresh()->status)->toBe(OrderStatus::Received);

        // Replay: same event id must not re-apply.
        $this->call('POST', '/webhooks/payments/stripe', [], [], [], [
            'HTTP_Stripe-Signature' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();
        expect($order->fresh()->statusHistory()->count())->toBe(1);
    });

    it('rejects a JazzCash callback with a bad secure hash', function (): void {
        config([
            'payment.gateways.jazzcash.merchant_id' => 'M1',
            'payment.gateways.jazzcash.integrity_salt' => 'salt',
        ]);

        $this->post('/webhooks/payments/jazzcash', [
            'pp_TxnRefNo' => 'JC-1',
            'pp_ResponseCode' => '000',
            'pp_SecureHash' => 'DEADBEEF',
        ])->assertUnauthorized();
    });

    it('returns 404 for an unknown gateway', function (): void {
        $this->postJson('/webhooks/payments/bitcoin', [])->assertNotFound();
    });
});
