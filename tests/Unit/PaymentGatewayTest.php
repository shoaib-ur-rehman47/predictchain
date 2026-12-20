<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Payment gateway unit tests
|--------------------------------------------------------------------------
|
| Written against the REAL contract in app/Contracts/PaymentGateway.php
| and the REAL drivers (Stripe, JazzCash, Easypaisa, COD):
|
|   charge(Order, Payment, array $options = []): PaymentResult
|   refund(Payment, int $amountMinor, ?string $reason = null): PaymentResult
|   verifyWebhook(Request): bool
|   parseWebhook(Request): array
|
|   PaymentResult (readonly): status / reference / redirectUrl / raw /
|   message, with succeeded() / isPending() / failed(). A refund that
|   succeeds reports status 'refunded'.
|
| Stripe talks HTTP (no stripe-php) — Http::fake() stands in for the API.
| JazzCash builds a signed form — no HTTP at all. Easypaisa fetches a
| token, then initiates the transaction — two faked calls.
*/

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\CashOnDeliveryGateway;
use App\Services\Payments\EasypaisaGateway;
use App\Services\Payments\JazzCashGateway;
use App\Services\Payments\PaymentGatewayFactory;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\StripeGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

function makePayment(Order $order, array $overrides = []): Payment
{
    return Payment::create(array_merge([
        'order_id' => $order->id,
        'method' => PaymentMethod::Card,
        'gateway' => 'stripe',
        'reference' => null,
        'status' => PaymentStatus::Pending,
        'amount_minor' => $order->total_minor,
        'currency' => 'PKR',
    ], $overrides));
}

function stripeIntent(array $overrides = []): array
{
    return array_merge([
        'id' => 'pi_test_123',
        'object' => 'payment_intent',
        'amount' => 212200,
        'currency' => 'pkr',
        'status' => 'succeeded',
    ], $overrides);
}

// ---------------------------------------------------------------- COD

test('cash on delivery charges as a pending promise to collect', function (): void {
    $order = makeOrder();
    $payment = makePayment($order, ['method' => PaymentMethod::CashOnDelivery, 'gateway' => 'cod']);

    $result = app(CashOnDeliveryGateway::class)->charge($order, $payment);

    expect($result->isPending())->toBeTrue()
        ->and($result->reference)->toBe('COD-'.$order->order_number)
        ->and($result->raw['collect_on'])->toBe('delivery')
        ->and($result->redirectUrl)->toBeNull();
});

test('cash on delivery refunds in cash up to the paid amount, never more', function (): void {
    $order = makeOrder();
    $payment = makePayment($order, [
        'method' => PaymentMethod::CashOnDelivery, 'gateway' => 'cod',
        'reference' => 'COD-'.$order->order_number, 'status' => PaymentStatus::Paid,
    ]);
    $gateway = app(CashOnDeliveryGateway::class);

    $ok = $gateway->refund($payment, 100000, 'Customer changed mind');
    expect($ok->status)->toBe('refunded')
        ->and($ok->reference)->toBe('COD-'.$order->order_number)
        ->and($ok->raw['handed_back_as'])->toBe('cash');

    $tooMuch = $gateway->refund($payment, $order->total_minor + 1);
    expect($tooMuch->isFailed())->toBeTrue()
        ->and($tooMuch->message)->toContain('exceeds the payment amount');
});

test('cash on delivery has no webhooks — verify always fails closed', function (): void {
    $gateway = app(CashOnDeliveryGateway::class);
    $request = Request::create('/webhooks/payments/cod', 'POST');

    expect($gateway->verifyWebhook($request))->toBeFalse()
        ->and($gateway->parseWebhook($request)['status'])->toBe('failed');
});

test('the cod gateway claims cod and cash, nothing else', function (): void {
    $gateway = app(CashOnDeliveryGateway::class);

    expect($gateway->gatewayName())->toBe('cod')
        ->and($gateway->supportsMethod('cod'))->toBeTrue()
        ->and($gateway->supportsMethod('cash'))->toBeTrue()
        ->and($gateway->supportsMethod('card'))->toBeFalse();
});

// ---------------------------------------------------------------- Stripe

test('stripe charge succeeds and returns the payment intent id', function (): void {
    Http::fake([
        'https://api.stripe.com/v1/payment_intents' => Http::response(stripeIntent(), 200),
    ]);

    $order = makeOrder();
    $payment = makePayment($order, ['reference' => 'pi_test_123']);

    $result = app(StripeGateway::class)->charge($order, $payment);

    expect($result->isSucceeded())->toBeTrue()
        ->and($result->reference)->toBe('pi_test_123')
        ->and($result->raw['status'])->toBe('succeeded');

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://api.stripe.com/v1/payment_intents'
            && $request->hasHeader('Idempotency-Key', 'pi_test_123')
            && $request->data()['amount'] === 212200
            && $request->data()['currency'] === 'pkr'
            && $request->data()['metadata[order_number]'] !== null;
    });
});

test('stripe charge that needs 3-D Secure returns requires_action with the client secret', function (): void {
    Http::fake([
        'https://api.stripe.com/v1/payment_intents' => Http::response(stripeIntent([
            'status' => 'requires_action',
            'client_secret' => 'pi_test_123_secret_abc',
        ]), 200),
    ]);

    $order = makeOrder();
    $result = app(StripeGateway::class)->charge($order, makePayment($order));

    expect($result->status)->toBe('requires_action')
        ->and($result->reference)->toBe('pi_test_123')
        ->and($result->raw['client_secret'])->toBe('pi_test_123_secret_abc')
        ->and($result->isSucceeded())->toBeFalse()
        ->and($result->isFailed())->toBeFalse();
});

test('stripe charge failure surfaces the provider error message', function (): void {
    Http::fake([
        'https://api.stripe.com/v1/payment_intents' => Http::response([
            'error' => ['message' => 'Your card was declined.'],
        ], 402),
    ]);

    $order = makeOrder();
    $result = app(StripeGateway::class)->charge($order, makePayment($order));

    expect($result->isFailed())->toBeTrue()
        ->and($result->message)->toBe('Your card was declined.');
});

test('stripe refund posts the intent and amount and returns refunded', function (): void {
    Http::fake([
        'https://api.stripe.com/v1/refunds' => Http::response(['id' => 're_test_1', 'status' => 'succeeded'], 200),
    ]);

    $payment = makePayment(makeOrder(), ['reference' => 'pi_test_123', 'status' => PaymentStatus::Paid]);

    $result = app(StripeGateway::class)->refund($payment, 100000, 'Customer changed mind');

    expect($result->status)->toBe('refunded')
        ->and($result->reference)->toBe('re_test_1');

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://api.stripe.com/v1/refunds'
            && $request->data()['payment_intent'] === 'pi_test_123'
            && (int) $request->data()['amount'] === 100000;
    });
});

test('stripe refund without a reference fails before any http call', function (): void {
    Http::fake();

    $result = app(StripeGateway::class)->refund(makePayment(makeOrder(), ['reference' => null]), 1000);

    expect($result->isFailed())->toBeTrue()
        ->and($result->message)->toContain('no Stripe reference');
    Http::assertNothingSent();
});

// ---------------------------------------------------------------- JazzCash

test('jazzcash charge builds a signed form and returns pending', function (): void {
    $order = makeOrder();
    $payment = makePayment($order, ['method' => PaymentMethod::JazzCash, 'gateway' => 'jazzcash']);

    $result = app(JazzCashGateway::class)->charge($order, $payment);

    expect($result->isPending())->toBeTrue()
        ->and($result->reference)->toBe('JC-'.$order->order_number)
        ->and($result->redirectUrl)->toStartWith('https://sandbox.jazzcash.com.pk/')
        ->and($result->raw['form_fields']['pp_TxnType'])->toBe('MPAY')
        ->and($result->raw['form_fields']['pp_Amount'])->toBe((string) $order->total_minor)
        ->and($result->raw['form_fields']['pp_BillReference'])->toBe($order->order_number);

    // The form's own hash must verify — a tampered field must not.
    $gateway = app(JazzCashGateway::class);
    $fields = $result->raw['form_fields'];
    expect($gateway->secureHash($fields))->toBe($fields['pp_SecureHash']);
    $tampered = array_merge($fields, ['pp_Amount' => '1']);
    expect($gateway->secureHash($tampered))->not->toBe($fields['pp_SecureHash']);
});

test('jazzcash secure hash is order-independent and ignores the hash field itself', function (): void {
    $gateway = app(JazzCashGateway::class);

    $a = ['pp_B' => '2', 'pp_A' => '1', 'pp_SecureHash' => 'stale'];
    $b = ['pp_A' => '1', 'pp_B' => '2'];

    expect($gateway->secureHash($a))->toBe($gateway->secureHash($b));
});

test('jazzcash refunds go through the merchant portal, not an api', function (): void {
    $payment = makePayment(makeOrder(), ['method' => PaymentMethod::JazzCash, 'gateway' => 'jazzcash', 'reference' => 'JC-1']);

    $result = app(JazzCashGateway::class)->refund($payment, 100000);

    expect($result->isPending())->toBeTrue()
        ->and($result->message)->toContain('merchant portal');
});

// ---------------------------------------------------------------- Easypaisa

test('easypaisa charge fetches a token then initiates and returns pending with a payment url', function (): void {
    Http::fake([
        '*/api/v1/token' => Http::response(['authToken' => 'ep-token-1'], 200),
        '*/api/v1/initiate-transaction' => Http::response([
            'paymentUrl' => 'https://easypaystg.easypaisa.com.pk/pay/ep-1',
            'transactionId' => 'TXN-EP-1',
        ], 200),
    ]);

    $order = makeOrder();
    $payment = makePayment($order, ['method' => PaymentMethod::Easypaisa, 'gateway' => 'easypaisa']);

    $result = app(EasypaisaGateway::class)->charge($order, $payment);

    expect($result->isPending())->toBeTrue()
        ->and($result->reference)->toBe('EP-'.$order->order_number)
        ->and($result->redirectUrl)->toBe('https://easypaystg.easypaisa.com.pk/pay/ep-1');

    Http::assertSent(function ($request) use ($order): bool {
        return str_ends_with($request->url(), '/api/v1/initiate-transaction')
            && $request->data()['transactionAmount'] === '2122.00'
            && $request->data()['transactionReferenceNumber'] === 'EP-'.$order->order_number;
    });
});

test('easypaisa charge fails closed when the token cannot be fetched', function (): void {
    Http::fake([
        '*/api/v1/token' => Http::response(['error' => 'bad store'], 401),
    ]);

    $result = app(EasypaisaGateway::class)->charge(makeOrder(), makePayment(makeOrder(), ['method' => PaymentMethod::Easypaisa]));

    expect($result->isFailed())->toBeTrue()
        ->and($result->message)->toContain('Could not start the Easypaisa payment');
});

test('easypaisa refunds go through the merchant portal, not an api', function (): void {
    $payment = makePayment(makeOrder(), ['method' => PaymentMethod::Easypaisa, 'gateway' => 'easypaisa', 'reference' => 'EP-1']);

    $result = app(EasypaisaGateway::class)->refund($payment, 100000);

    expect($result->isPending())->toBeTrue()
        ->and($result->message)->toContain('merchant portal');
});

// ---------------------------------------------------------------- Factory

test('the factory resolves gateways by name and by payment method', function (): void {
    $factory = app(PaymentGatewayFactory::class);

    expect($factory->forGateway('cod'))->toBeInstanceOf(CashOnDeliveryGateway::class)
        ->and($factory->forGateway('stripe'))->toBeInstanceOf(StripeGateway::class)
        ->and($factory->forGateway('jazzcash'))->toBeInstanceOf(JazzCashGateway::class)
        ->and($factory->forGateway('easypaisa'))->toBeInstanceOf(EasypaisaGateway::class)
        ->and($factory->forMethod('card'))->toBeInstanceOf(StripeGateway::class)
        ->and($factory->forMethod('cash'))->toBeInstanceOf(CashOnDeliveryGateway::class)
        ->and($factory->forMethod('cod'))->toBeInstanceOf(CashOnDeliveryGateway::class)
        ->and($factory->forMethod('jazzcash'))->toBeInstanceOf(JazzCashGateway::class)
        ->and($factory->forMethod('easypaisa'))->toBeInstanceOf(EasypaisaGateway::class);
});

test('the factory fails loudly on unknown gateways and methods', function (): void {
    $factory = app(PaymentGatewayFactory::class);

    expect(fn () => $factory->forGateway('bitcoin'))->toThrow(InvalidArgumentException::class, 'not configured')
        ->and(fn () => $factory->forMethod('bitcoin'))->toThrow(InvalidArgumentException::class, 'No payment gateway supports method');
});

test('payment result helpers report the three states exactly', function (): void {
    expect(PaymentResult::succeeded('ref-1')->isSucceeded())->toBeTrue()
        ->and(PaymentResult::pending('ref-1')->isPending())->toBeTrue()
        ->and(PaymentResult::failed('nope')->isFailed())->toBeTrue()
        ->and(PaymentResult::succeeded('ref-1')->isFailed())->toBeFalse()
        ->and(PaymentResult::failed('nope')->isSucceeded())->toBeFalse();
});
