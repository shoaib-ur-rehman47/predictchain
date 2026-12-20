<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Payment webhook feature tests
|--------------------------------------------------------------------------
|
| Written against the REAL webhook controller
| (app/Http/Controllers/PaymentWebhookController.php) and the REAL
| gateway drivers (Stripe, JazzCash, Easypaisa, COD):
|
|   POST /webhooks/payments/{stripe|jazzcash|easypaisa} (throttle:120,1)
|   1. Signature verified BEFORE the body is read — bad signature -> 401.
|   2. Deduplicated by provider event id (24h cache) — repeat -> 200 ack.
|   3. Payment found by gateway reference (or order number), applied
|      once — an already-paid payment is not re-applied.
|   4. Success: payment -> paid, order pending_payment -> received.
|      Failure: payment -> failed, order stays pending_payment.
|      Unknown reference: logged, acked 200 (provider stops retrying).
|
| Signatures, verified in code:
|   Stripe:    header "Stripe-Signature: t=<ts>,v1=<hmac-sha256>" over
|              "<ts>.<raw body>" with STRIPE_WEBHOOK_SECRET, ts within 300s.
|   JazzCash:  form POST; pp_SecureHash = strtoupper(HMAC-SHA256(
|              salt + "&" + implode("&", sorted pp_ values), salt)).
|   Easypaisa: header X-Easypaisa-Signature = HMAC-SHA256(raw body, hash key).
*/

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\EasypaisaGateway;
use App\Services\Payments\JazzCashGateway;
use App\Services\Payments\StripeGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

function webhookStripeRequest(string $payload, string $signatureHeader): Request
{
    return Request::create(
        '/webhooks/payments/stripe',
        'POST',
        [],
        [],
        [],
        ['HTTP_STRIPE_SIGNATURE' => $signatureHeader, 'CONTENT_TYPE' => 'application/json'],
        $payload,
    );
}

function webhookStripeSignature(string $payload, string $secret, ?int $timestamp = null): string
{
    $timestamp ??= time();

    return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
}

function stripeSucceededPayload(Order $order, string $reference = 'pi_test_123', string $eventId = 'evt_test_1'): string
{
    return (string) json_encode([
        'id' => $eventId,
        'type' => 'payment_intent.succeeded',
        'data' => ['object' => [
            'id' => $reference,
            'amount_received' => $order->total_minor,
            'metadata' => ['order_number' => $order->order_number],
        ]],
    ]);
}

function makeCardPayment(Order $order, string $reference = 'pi_test_123'): Payment
{
    return Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Card,
        'gateway' => 'stripe',
        'reference' => $reference,
        'status' => PaymentStatus::Pending,
        'amount_minor' => $order->total_minor,
        'currency' => 'PKR',
    ]);
}

// ---------------------------------------------------------------- Tier A

test('a correctly signed stripe webhook verifies', function (): void {
    $payload = stripeSucceededPayload(makeOrder());
    $secret = config('payment.gateways.stripe.webhook_secret');

    expect(app(StripeGateway::class)->verifyWebhook(
        webhookStripeRequest($payload, webhookStripeSignature($payload, $secret))
    ))->toBeTrue();
});

test('a forged or unsigned stripe webhook is rejected', function (): void {
    $payload = stripeSucceededPayload(makeOrder());
    $secret = config('payment.gateways.stripe.webhook_secret');

    $gateway = app(StripeGateway::class);

    expect($gateway->verifyWebhook(webhookStripeRequest($payload, webhookStripeSignature($payload, 'attacker-secret'))))->toBeFalse()
        ->and($gateway->verifyWebhook(webhookStripeRequest($payload, '')))->toBeFalse()
        ->and($gateway->verifyWebhook(webhookStripeRequest($payload, 'v1='.hash_hmac('sha256', 'x', $secret))))->toBeFalse()
        ->and($gateway->verifyWebhook(webhookStripeRequest('{"tampered":true}', webhookStripeSignature($payload, $secret))))->toBeFalse();
});

test('a stripe webhook with a stale timestamp is rejected', function (): void {
    $payload = stripeSucceededPayload(makeOrder());
    $secret = config('payment.gateways.stripe.webhook_secret');

    expect(app(StripeGateway::class)->verifyWebhook(
        webhookStripeRequest($payload, webhookStripeSignature($payload, $secret, time() - 3600))
    ))->toBeFalse();
});

test('jazzcash verifies its secure hash over the sorted pp_ fields', function (): void {
    $gateway = app(JazzCashGateway::class);

    $fields = [
        'pp_MerchantID' => '123456',
        'pp_TxnRefNo' => 'JC-FB-1',
        'pp_Amount' => '212200',
        'pp_BillReference' => 'FB-20261207-0001',
        'pp_ResponseCode' => '000',
        'pp_RetreivalReferenceNo' => 'RET-1',
    ];
    $fields['pp_SecureHash'] = $gateway->secureHash($fields);

    $request = Request::create('/webhooks/payments/jazzcash', 'POST', $fields);

    expect($gateway->verifyWebhook($request))->toBeTrue();

    $tampered = array_merge($fields, ['pp_Amount' => '1']);
    expect($gateway->verifyWebhook(Request::create('/webhooks/payments/jazzcash', 'POST', $tampered)))->toBeFalse();
    expect($gateway->verifyWebhook(Request::create('/webhooks/payments/jazzcash', 'POST', ['pp_Amount' => '1'])))->toBeFalse();

    $parsed = $gateway->parseWebhook($request);
    expect($parsed['reference'])->toBe('JC-FB-1')
        ->and($parsed['order_number'])->toBe('FB-20261207-0001')
        ->and($parsed['amount_minor'])->toBe(212200)
        ->and($parsed['status'])->toBe('succeeded')
        ->and($parsed['event_id'])->toBe('JC-FB-1:RET-1');
});

test('easypaisa verifies the body signature header', function (): void {
    $gateway = app(EasypaisaGateway::class);
    $key = config('payment.gateways.easypaisa.hash_key');

    $body = (string) json_encode([
        'transactionId' => 'TXN-EP-1',
        'transactionReferenceNumber' => 'EP-FB-1',
        'orderNumber' => 'FB-20261207-0001',
        'transactionAmount' => '2122.00',
        'responseCode' => '000',
    ]);
    $sig = hash_hmac('sha256', $body, $key);

    $good = Request::create('/webhooks/payments/easypaisa', 'POST', [], [], [], [
        'HTTP_X_EASYPAISA_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json',
    ], $body);
    $bad = Request::create('/webhooks/payments/easypaisa', 'POST', [], [], [], [
        'HTTP_X_EASYPAISA_SIGNATURE' => 'forged', 'CONTENT_TYPE' => 'application/json',
    ], $body);

    expect($gateway->verifyWebhook($good))->toBeTrue()
        ->and($gateway->verifyWebhook($bad))->toBeFalse();

    $parsed = $gateway->parseWebhook($good);
    expect($parsed['reference'])->toBe('EP-FB-1')
        ->and($parsed['order_number'])->toBe('FB-20261207-0001')
        ->and($parsed['amount_minor'])->toBe(212200)
        ->and($parsed['status'])->toBe('succeeded');
});

test('a stripe refund without a reference fails instead of calling the api', function (): void {
    $order = makeOrder();
    $payment = Payment::create([
        'order_id' => $order->id,
        'method' => PaymentMethod::Card,
        'gateway' => 'stripe',
        'reference' => null,
        'status' => PaymentStatus::Pending,
        'amount_minor' => $order->total_minor,
        'currency' => 'PKR',
    ]);

    Http::fake();

    $result = app(StripeGateway::class)->refund($payment, 1000);

    expect($result->isFailed())->toBeTrue();
    Http::assertNothingSent();
});

// ---------------------------------------------------------------- Tier B

test('HTTP: a signed stripe webhook is accepted and an unsigned one is rejected', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'pending_payment']);
    makeCardPayment($order);

    $payload = stripeSucceededPayload($order);
    $secret = config('payment.gateways.stripe.webhook_secret');

    $this->call('POST', '/webhooks/payments/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => webhookStripeSignature($payload, $secret),
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk()->assertJsonFragment(['message' => 'OK']);

    expect($order->fresh()->status)->toBe(OrderStatus::Received);
    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id, 'reference' => 'pi_test_123', 'status' => 'paid',
    ]);

    $this->call('POST', '/webhooks/payments/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => 't=1,v1=forged',
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertStatus(401);
});

test('HTTP: delivering the same stripe event twice applies it once', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'pending_payment']);
    makeCardPayment($order);

    $payload = stripeSucceededPayload($order);
    $secret = config('payment.gateways.stripe.webhook_secret');
    $headers = [
        'HTTP_STRIPE_SIGNATURE' => webhookStripeSignature($payload, $secret),
        'CONTENT_TYPE' => 'application/json',
    ];

    $this->call('POST', '/webhooks/payments/stripe', [], [], [], $headers, $payload)->assertOk();
    $second = $this->call('POST', '/webhooks/payments/stripe', [], [], [], $headers, $payload);
    $second->assertOk(); // acked, not re-applied

    expect(Payment::where('order_id', $order->id)->where('status', PaymentStatus::Paid)->count())->toBe(1)
        ->and($order->fresh()->statusHistory()->where('to_status', 'received')->count())->toBe(1);
});

test('HTTP: a failed stripe webhook marks the payment failed and leaves the order pending', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'pending_payment']);
    makeCardPayment($order, 'pi_test_999');

    $payload = (string) json_encode([
        'id' => 'evt_test_2',
        'type' => 'payment_intent.payment_failed',
        'data' => ['object' => ['id' => 'pi_test_999', 'amount' => $order->total_minor, 'metadata' => ['order_number' => $order->order_number]]],
    ]);
    $secret = config('payment.gateways.stripe.webhook_secret');

    $this->call('POST', '/webhooks/payments/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => webhookStripeSignature($payload, $secret),
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk();

    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id, 'reference' => 'pi_test_999', 'status' => 'failed',
    ]);
    expect($order->fresh()->status)->toBe(OrderStatus::PendingPayment);
});

test('HTTP: a webhook for an unknown reference is acknowledged, not retried', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'pending_payment']);

    $payload = stripeSucceededPayload($order, 'pi_unknown', 'evt_unknown_1');
    $secret = config('payment.gateways.stripe.webhook_secret');

    $this->call('POST', '/webhooks/payments/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => webhookStripeSignature($payload, $secret),
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk()->assertJsonFragment(['message' => 'Payment not found, acknowledged.']);

    expect($order->fresh()->status)->toBe(OrderStatus::PendingPayment);
});

test('HTTP: a jazzcash callback with a valid secure hash is accepted', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'pending_payment']);
    Payment::create([
        'order_id' => $order->id, 'method' => PaymentMethod::JazzCash, 'gateway' => 'jazzcash',
        'reference' => 'JC-'.$order->order_number, 'status' => PaymentStatus::Pending,
        'amount_minor' => $order->total_minor, 'currency' => 'PKR',
    ]);

    $gateway = app(JazzCashGateway::class);
    $fields = [
        'pp_MerchantID' => '123456',
        'pp_TxnRefNo' => 'JC-'.$order->order_number,
        'pp_Amount' => (string) $order->total_minor,
        'pp_BillReference' => $order->order_number,
        'pp_ResponseCode' => '000',
        'pp_RetreivalReferenceNo' => 'RET-1',
    ];
    $fields['pp_SecureHash'] = $gateway->secureHash($fields);

    $this->post('/webhooks/payments/jazzcash', $fields)->assertOk();

    expect($order->fresh()->status)->toBe(OrderStatus::Received);
    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id, 'reference' => 'JC-'.$order->order_number, 'status' => 'paid',
    ]);
});

test('HTTP: a jazzcash callback with a bad secure hash is rejected', function (): void {
    $this->post('/webhooks/payments/jazzcash', [
        'pp_MerchantID' => '123456',
        'pp_TxnRefNo' => 'TXN-1',
        'pp_Amount' => '212200',
        'pp_ResponseCode' => '000',
        'pp_SecureHash' => 'badhash',
    ])->assertStatus(401);
});

test('HTTP: an easypaisa callback with a valid signature is accepted', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'pending_payment']);
    Payment::create([
        'order_id' => $order->id, 'method' => PaymentMethod::Easypaisa, 'gateway' => 'easypaisa',
        'reference' => 'EP-'.$order->order_number, 'status' => PaymentStatus::Pending,
        'amount_minor' => $order->total_minor, 'currency' => 'PKR',
    ]);

    $key = config('payment.gateways.easypaisa.hash_key');
    $body = (string) json_encode([
        'transactionId' => 'TXN-EP-1',
        'transactionReferenceNumber' => 'EP-'.$order->order_number,
        'orderNumber' => $order->order_number,
        'transactionAmount' => '2122.00',
        'responseCode' => '000',
    ]);

    $this->call('POST', '/webhooks/payments/easypaisa', [], [], [], [
        'HTTP_X_EASYPAISA_SIGNATURE' => hash_hmac('sha256', $body, $key),
        'CONTENT_TYPE' => 'application/json',
    ], $body)->assertOk();

    expect($order->fresh()->status)->toBe(OrderStatus::Received);
    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id, 'reference' => 'EP-'.$order->order_number, 'status' => 'paid',
    ]);
});

test('HTTP: an easypaisa callback with a bad signature is rejected', function (): void {
    $body = (string) json_encode(['transactionReferenceNumber' => 'EP-X', 'responseCode' => '000']);

    $this->call('POST', '/webhooks/payments/easypaisa', [], [], [], [
        'HTTP_X_EASYPAISA_SIGNATURE' => 'badhash',
        'CONTENT_TYPE' => 'application/json',
    ], $body)->assertStatus(401);
});
