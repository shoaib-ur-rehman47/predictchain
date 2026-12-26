<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Online ordering feature tests (channel = online)
|--------------------------------------------------------------------------
|
| TWO TIERS in this file.
|
| Tier A — service level (CartService, OrderService, PromoService): the
| cart and checkout services that actually exist. The browser's cart is
| never trusted: prices are re-read from the database and the checkout
| idempotency key guards duplicates.
|
| Tier B — HTTP level, against the REAL routes in routes/web.php and
| routes/online.php (PublicController, OnlineOrderController):
|   GET  /menu, GET /menu/{item:slug}, GET /track
|   GET  /checkout, POST /checkout (throttle:10,1, 302 redirect)
|   GET  /order/{order:order_number} (confirmation; needs session
|        predictchain.last_order_id)
|   GET  /api/orders/{order_number}?phone=... (tracking API)
| The cart is seeded in HTTP tests with withSession() on the real
| session key CartService::SESSION_KEY ('predictchain.cart.v1').
|
| Money is integer minor units (PKR paisa). Seeded defaults used below:
| branch tax 16%, delivery fee Rs 150 (15000), minimum order Rs 500
| (50000). Item: Rs 850 burger (85000).
|   2 x Rs 850 = subtotal 170000, tax 16% = 27200, delivery 15000,
|   total 212200. With WELCOME10: discount 17000, tax on 153000 = 24480,
|   total 192480. COD orders land in status "received"; card orders in
|   "pending_payment" (see OrderService).
|
|   POST /orders/{order}/cancel (throttle:10,1; phone, session or
|        authenticated owner; 403 without a credential, 422 past the
|        preparing cutoff)
|
| NOT LANDED: POST /promo/validate does not exist — promo validation
| lives in PromoService::findValid (tested in Tier A).
*/

use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function onlineCart(): CartService
{
    return app(CartService::class);
}

function onlineCheckoutData(array $overrides = []): array
{
    return array_merge([
        'idempotency_key' => (string) Str::uuid(),
        'customer_name' => 'Ayesha Khan',
        'customer_phone' => '03001234567',
        'customer_email' => null,
        'fulfillment' => 'delivery',
        'payment_method' => 'cod',
        'address_line' => 'House 12, Street 4',
        'area' => 'Gulshan-e-Iqbal',
        'city' => 'Karachi',
        'latitude' => null,
        'longitude' => null,
        'scheduled_type' => 'asap',
        'scheduled_for' => null,
        'promo_code' => null,
        'special_note' => null,
    ], $overrides);
}

/** Seed the real session cart (as the Livewire cart would) for one HTTP checkout. */
function seedSessionCart(Item $item, int $qty = 2): array
{
    $key = CartService::lineKey($item->id, null, [], [], null);

    return [
        CartService::SESSION_KEY => [
            $key => [
                'key' => $key,
                'item_id' => $item->id,
                'variant_id' => null,
                'addon_ids' => [],
                'removed' => [],
                'note' => null,
                'qty' => $qty,
            ],
        ],
    ];
}

function placeOnlineOrder(array $dataOverrides = [], ?Item $item = null, int $qty = 2): Order
{
    $branch = $dataOverrides['branch'] ?? makeOpenBranch();
    unset($dataOverrides['branch']);
    $item ??= makeItem(['branch_id' => $branch->id]);

    onlineCart()->add($item->id, null, [], [], null, $qty);

    return app(OrderService::class)->createOnlineOrder(
        onlineCheckoutData(array_merge(['branch_id' => $branch->id], $dataOverrides)),
        null,
        onlineCart(),
    );
}

// ---------------------------------------------------------------- Tier A

test('the home page and the api health check respond', function (): void {
    $this->get('/')->assertOk();
    $this->get('/api/health')->assertOk()->assertJson(['status' => 'ok']);
});

test('cart adds lines, sums quantities and re-prices from the database', function (): void {
    $item = makeItem();

    onlineCart()->add($item->id, null, [], [], null, 1);
    onlineCart()->add($item->id, null, [], [], null, 1);

    expect(onlineCart()->count())->toBe(2)
        ->and(onlineCart()->lines())->toHaveCount(1);

    $priced = onlineCart()->pricedLines();
    expect($priced)->toHaveCount(1)
        ->and($priced[0]['unit_price_minor'])->toBe(85000)
        ->and($priced[0]['line_total_minor'])->toBe(170000);

    // A price change in the database is picked up immediately — the
    // browser never supplies a price.
    $item->update(['base_price_minor' => 90000]);
    expect(onlineCart()->pricedLines()[0]['line_total_minor'])->toBe(180000);
});

test('cart caps quantity per line at twenty', function (): void {
    $item = makeItem();

    onlineCart()->add($item->id, null, [], [], null, 25);

    expect(onlineCart()->lines()[0]['qty'])->toBe(20);
});

test('cart drops lines whose item went unavailable and rewrites the session', function (): void {
    $item = makeItem();
    onlineCart()->add($item->id, null, [], [], null, 2);

    $item->update(['is_available' => false]);

    expect(onlineCart()->pricedLines())->toBeEmpty()
        ->and(onlineCart()->lines())->toBeEmpty();
});

test('adding an unavailable item throws instead of entering the cart', function (): void {
    $item = makeItem(['is_available' => false]);

    // CartService's docblock promises InvalidArgumentException, but the
    // implementation throws ModelNotFoundException via findOrFail —
    // the test asserts the implementation; see the Slice 5 report.
    expect(fn () => onlineCart()->add($item->id, null, [], [], null, 1))
        ->toThrow(ModelNotFoundException::class);
});

test('merge on login collapses duplicate configurations into one line', function (): void {
    $item = makeItem();
    $key = CartService::lineKey($item->id, null, [], [], null);

    Session::put(CartService::SESSION_KEY, [
        'a' => ['key' => 'a', 'item_id' => $item->id, 'variant_id' => null, 'addon_ids' => [], 'removed' => [], 'note' => null, 'qty' => 1],
        'b' => ['key' => 'b', 'item_id' => $item->id, 'variant_id' => null, 'addon_ids' => [], 'removed' => [], 'note' => null, 'qty' => 2],
    ]);

    onlineCart()->mergeOnLogin();

    $lines = onlineCart()->lines();
    expect($lines)->toHaveCount(1)
        ->and($lines[0]['qty'])->toBe(3)
        ->and($lines[0]['key'])->toBe($key);
});

test('checkout creates a cash-on-delivery order with server-calculated totals', function (): void {
    $order = placeOnlineOrder();

    expect($order->channel->value)->toBe('online')
        ->and($order->fulfillment->value)->toBe('delivery')
        ->and($order->status)->toBe(OrderStatus::Received) // COD skips pending_payment
        ->and($order->order_number)->toStartWith('FB-')
        ->and($order->subtotal_minor)->toBe(170000)
        ->and($order->tax_minor)->toBe(27200)
        ->and($order->delivery_fee_minor)->toBe(15000)
        ->and($order->total_minor)->toBe(212200)
        ->and($order->items()->count())->toBe(1)
        ->and($order->items()->first()->line_total_minor)->toBe(170000)
        ->and($order->customer->phone)->toBe('03001234567');

    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id,
        'method' => 'cod',
        'gateway' => 'cod',
        'status' => 'pending',
        'amount_minor' => 212200,
    ]);

    // The first history row records the placement itself.
    expect($order->statusHistory()->count())->toBe(1)
        ->and($order->statusHistory()->first()->to_status)->toBe('received');

    // The cart is cleared after a successful checkout.
    expect(onlineCart()->isEmpty())->toBeTrue();
});

test('easypaisa checkout lands in pending_payment until the gateway confirms', function (): void {
    $order = placeOnlineOrder(['payment_method' => 'easypaisa']);

    expect($order->status)->toBe(OrderStatus::PendingPayment);

    $this->assertDatabaseHas('payments', [
        'order_id' => $order->id,
        'method' => 'easypaisa',
        'gateway' => 'easypaisa',
        'status' => 'pending',
    ]);
});

test('checkout ignores any client-supplied total and recalculates from the menu', function (): void {
    $order = placeOnlineOrder(['total_minor' => 1, 'subtotal_minor' => 1, 'tax_minor' => 0]);

    expect($order->total_minor)->toBe(212200)->and($order->subtotal_minor)->toBe(170000);
});

test('checkout applies a valid promo code and records the redemption', function (): void {
    $promo = makePromotion(['code' => 'WELCOME10', 'type' => 'percent', 'value_minor' => 10]);

    $order = placeOnlineOrder(['promo_code' => 'welcome10']); // case-insensitive

    expect($order->promo_code)->toBe('WELCOME10')
        ->and($order->discount_minor)->toBe(17000)
        ->and($order->tax_minor)->toBe(24480)
        ->and($order->total_minor)->toBe(192480);

    $this->assertDatabaseHas('promo_redemptions', [
        'promotion_id' => $promo->id,
        'order_id' => $order->id,
        'discount_minor' => 17000,
    ]);
    expect($promo->fresh()->usage_count)->toBe(1);
});

test('checkout rejects an unknown or expired promo code', function (): void {
    $branch = makeOpenBranch();
    $item = makeItem(['branch_id' => $branch->id]);
    makePromotion(['code' => 'OLDCODE', 'ends_at' => now()->subDay()]);
    onlineCart()->add($item->id, null, [], [], null, 2);

    foreach (['NOPE', 'OLDCODE'] as $code) {
        try {
            app(OrderService::class)->createOnlineOrder(
                onlineCheckoutData(['branch_id' => $branch->id, 'promo_code' => $code]),
                null,
                onlineCart(),
            );
            $this->fail("Promo code {$code} should have been rejected.");
        } catch (ValidationException $e) {
            expect($e->errors())->toHaveKey('promo_code');
        }
    }

    expect(Order::count())->toBe(0);
});

test('a promo with a per-customer limit cannot be reused by the same phone', function (): void {
    makePromotion(['code' => 'WELCOME10', 'per_customer_limit' => 1]);

    placeOnlineOrder(['promo_code' => 'WELCOME10']);
    expect(Order::count())->toBe(1);

    $item = makeItem();
    onlineCart()->add($item->id, null, [], [], null, 2);
    $branch = Branch::firstOrFail();

    try {
        app(OrderService::class)->createOnlineOrder(
            onlineCheckoutData(['branch_id' => $branch->id, 'promo_code' => 'WELCOME10']),
            null,
            onlineCart(),
        );
        $this->fail('Second use of a one-per-customer promo should have been rejected.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('promo_code');
    }
});

test('checkout rejects an order below the delivery minimum', function (): void {
    $branch = makeOpenBranch();
    $cheap = makeItem(['name' => 'Small Fries', 'slug' => 'fries-'.Str::random(6), 'base_price_minor' => 20000, 'branch_id' => $branch->id]);
    onlineCart()->add($cheap->id, null, [], [], null, 1); // Rs 200 < Rs 500 minimum

    try {
        app(OrderService::class)->createOnlineOrder(
            onlineCheckoutData(['branch_id' => $branch->id]),
            null,
            onlineCart(),
        );
        $this->fail('Below-minimum delivery should have been rejected.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('cart')
            ->and($e->errors()['cart'][0])->toContain('minimum order');
    }

    expect(Order::count())->toBe(0);
});

test('checkout validates the delivery zone when coordinates are given', function (): void {
    $branch = makeOpenBranch();
    $branch->update(['latitude' => 24.8618, 'longitude' => 67.0093]); // Gulshan
    $item = makeItem(['branch_id' => $branch->id]);
    onlineCart()->add($item->id, null, [], [], null, 2);

    // Far outside the 5 km zone.
    try {
        app(OrderService::class)->createOnlineOrder(
            onlineCheckoutData(['branch_id' => $branch->id, 'latitude' => 25.5000, 'longitude' => 68.0000]),
            null,
            onlineCart(),
        );
        $this->fail('An out-of-zone address should have been rejected.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('address_line');
    }

    // Inside the zone: the zone fee (Rs 150) applies.
    $order = app(OrderService::class)->createOnlineOrder(
        onlineCheckoutData(['branch_id' => $branch->id, 'latitude' => 24.8700, 'longitude' => 67.0100]),
        null,
        onlineCart(),
    );
    expect($order->delivery_fee_minor)->toBe(15000);
});

test('pickup checkout charges no delivery fee', function (): void {
    $order = placeOnlineOrder(['fulfillment' => 'pickup', 'payment_method' => 'cod']);

    expect($order->fulfillment->value)->toBe('pickup')
        ->and($order->delivery_fee_minor)->toBe(0)
        ->and($order->delivery_address)->toBeNull()
        ->and($order->total_minor)->toBe(197200);
});

test('resubmitting the same idempotency key creates only one order', function (): void {
    $key = (string) Str::uuid();
    $first = placeOnlineOrder(['idempotency_key' => $key]);

    $branch = Branch::firstOrFail();
    $item = Item::firstOrFail();
    onlineCart()->add($item->id, null, [], [], null, 2);
    $second = app(OrderService::class)->createOnlineOrder(
        onlineCheckoutData(['branch_id' => $branch->id, 'idempotency_key' => $key]),
        null,
        onlineCart(),
    );

    expect(Order::count())->toBe(1)
        ->and($second->id)->toBe($first->id)
        ->and($second->order_number)->toBe($first->order_number);
});

test('checkout fails cleanly when the item became unavailable after being added', function (): void {
    $branch = makeOpenBranch();
    $item = makeItem(['branch_id' => $branch->id]);
    onlineCart()->add($item->id, null, [], [], null, 2);

    $item->update(['is_available' => false]);

    try {
        app(OrderService::class)->createOnlineOrder(
            onlineCheckoutData(['branch_id' => $branch->id]),
            null,
            onlineCart(),
        );
        $this->fail('Checkout with an emptied cart should have been rejected.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('cart');
    }

    expect(Order::count())->toBe(0);
});

test('a blocked customer cannot place an order', function (): void {
    $branch = makeOpenBranch();
    $item = makeItem(['branch_id' => $branch->id]);
    Customer::create(['name' => 'Blocked', 'phone' => '03001234567', 'is_blocked' => true]);
    onlineCart()->add($item->id, null, [], [], null, 2);

    try {
        app(OrderService::class)->createOnlineOrder(
            onlineCheckoutData(['branch_id' => $branch->id]),
            null,
            onlineCart(),
        );
        $this->fail('A blocked customer should have been rejected.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('customer_phone');
    }
});

test('a scheduled order is accepted for later inside opening hours', function (): void {
    $when = now(config('predictchain.timezone'))->addHours(2)->format('Y-m-d H:i:s');

    $order = placeOnlineOrder(['scheduled_type' => 'later', 'scheduled_for' => $when]);

    expect($order->scheduled_for)->not->toBeNull()
        ->and($order->status)->toBe(OrderStatus::Received);
});

test('a customer can cancel before preparing, but not once preparing has started', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'received']);
    $service = app(OrderService::class);

    expect($service->cancelOnlineOrder($order, '03001234567'))->toBeTrue()
        ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->fresh()->cancel_reason)->not->toBeNull();

    $cooking = makeOrder(['channel' => 'online', 'status' => 'preparing']);
    expect($service->cancelOnlineOrder($cooking, '03001234567'))->toBeFalse()
        ->and($cooking->fresh()->status)->toBe(OrderStatus::Preparing);

    // Wrong phone never cancels someone else's order.
    $someoneElses = makeOrder(['channel' => 'online', 'status' => 'received', 'customer_phone' => '03001111111']);
    expect($service->cancelOnlineOrder($someoneElses, '03001234567'))->toBeFalse()
        ->and($someoneElses->fresh()->status)->toBe(OrderStatus::Received);
});

test('phone numbers are normalised before the customer lookup', function (): void {
    $service = app(OrderService::class);

    expect($service->normalizePhone('+92 300 1234567'))->toBe('03001234567')
        ->and($service->normalizePhone('0092 300 1234567'))->toBe('03001234567')
        ->and($service->normalizePhone('0300-1234567'))->toBe('03001234567');
});

// ---------------------------------------------------------------- Tier B

test('HTTP: a guest can browse the menu and open an item detail page', function (): void {
    $branch = makeOpenBranch();
    $item = makeItem(['branch_id' => $branch->id, 'is_featured' => true]);
    makeItem(['name' => 'Chicken Shawarma', 'slug' => 'shawarma-'.Str::random(6), 'base_price_minor' => 45000, 'branch_id' => $branch->id]);

    $this->get('/menu')->assertOk()->assertSee($item->name)->assertSee('Chicken Shawarma');
    $this->get('/menu/'.$item->slug)->assertOk()->assertSee($item->name)->assertSee('Rs 850');
});

test('HTTP: the menu hides unavailable items', function (): void {
    $branch = makeOpenBranch();
    $visible = makeItem(['branch_id' => $branch->id]);
    $hidden = makeItem(['name' => 'Sold Out Burger', 'slug' => 'sold-out-'.Str::random(6), 'is_available' => false, 'branch_id' => $branch->id]);

    $this->get('/menu')->assertOk()->assertSee($visible->name)->assertDontSee($hidden->name);
});

test('HTTP: the public menu API exposes prices but never cost prices', function (): void {
    $item = makeItem(['cost_price_minor' => 42000]);

    $response = $this->getJson('/api/menu')->assertOk();
    $first = $response->json('data.0');

    expect($first['name'])->toBe($item->name)
        ->and($first['price_minor'])->toBe(85000);
    $this->assertStringNotContainsString('cost_price', $response->getContent());
    $this->assertStringNotContainsString('42000', $response->getContent());
});

test('HTTP: checkout through the endpoint creates the order and redirects to confirmation', function (): void {
    $branch = makeOpenBranch();
    $item = makeItem(['branch_id' => $branch->id]);

    $response = $this->withSession(seedSessionCart($item, 2))
        ->post('/checkout', onlineCheckoutData(['branch_id' => $branch->id]));

    $order = Order::latest('id')->firstOrFail();
    $response->assertRedirect('/order/'.$order->order_number);
    expect($order->total_minor)->toBe(212200)
        ->and($order->status)->toBe(OrderStatus::Received);

    // The confirmation page is private to the person who placed the order:
    // without the session key the checkout sets, it is forbidden.
    // Note: Laravel's test client carries the session cookie from the
    // checkout POST into the next request, so the key is still present
    // here — flush it to simulate a fresh browser with no session key.
    $this->flushSession();
    $this->get('/order/'.$order->order_number)->assertForbidden();

    // With the session key set by the checkout, it renders.
    $this->withSession(['predictchain.last_order_id' => $order->id])
        ->get('/order/'.$order->order_number)
        ->assertOk()
        ->assertSee($order->order_number);
});

test('HTTP: checkout ignores a client-supplied total', function (): void {
    $branch = makeOpenBranch();
    $item = makeItem(['branch_id' => $branch->id]);

    $this->withSession(seedSessionCart($item, 2))
        ->post('/checkout', onlineCheckoutData([
            'branch_id' => $branch->id, 'total_minor' => 1, 'subtotal_minor' => 1,
        ]))->assertRedirect();

    expect(Order::latest('id')->firstOrFail()->total_minor)->toBe(212200);
});

test('HTTP: checkout rejects bad phone numbers, bad payment methods and missing addresses', function (): void {
    $branch = makeOpenBranch();
    $item = makeItem(['branch_id' => $branch->id]);

    $this->withSession(seedSessionCart($item, 2))
        ->postJson('/checkout', onlineCheckoutData([
            'branch_id' => $branch->id,
            'customer_phone' => 'not-a-phone',
            'payment_method' => 'barter',
        ]))->assertStatus(422)->assertJsonValidationErrors(['customer_phone', 'payment_method']);

    $this->withSession(seedSessionCart($item, 2))
        ->postJson('/checkout', onlineCheckoutData([
            'branch_id' => $branch->id,
            'address_line' => null, 'area' => null, 'city' => null,
        ]))->assertStatus(422)->assertJsonValidationErrors(['address_line']);

    expect(Order::count())->toBe(0);
});

test('HTTP: resubmitting the same idempotency key through the endpoint creates one order', function (): void {
    $branch = makeOpenBranch();
    $item = makeItem(['branch_id' => $branch->id]);
    $payload = onlineCheckoutData(['branch_id' => $branch->id]);

    $this->withSession(seedSessionCart($item, 2))->post('/checkout', $payload)->assertRedirect();
    $this->withSession(seedSessionCart($item, 2))->post('/checkout', $payload)->assertRedirect();

    expect(Order::count())->toBe(1);
});

test('HTTP: order tracking works by order number plus phone, and nothing else', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'received', 'customer_phone' => '03001234567']);

    $this->get('/track')->assertOk();

    $this->getJson('/api/orders/'.$order->order_number.'?phone=03001234567')
        ->assertOk()
        ->assertJsonFragment(['order_number' => $order->order_number]);

    $this->getJson('/api/orders/'.$order->order_number.'?phone=03009999999')->assertStatus(404);
});

test('HTTP: checkout attempts are throttled at ten per minute', function (): void {
    $branch = makeOpenBranch();
    $item = makeItem(['branch_id' => $branch->id]);
    $payload = onlineCheckoutData(['branch_id' => $branch->id]);

    $statuses = [];
    for ($i = 0; $i < 11; $i++) {
        $statuses[] = $this->withSession(seedSessionCart($item, 2))
            ->postJson('/checkout', $payload)->status();
    }

    // throttle:10,1 on POST /checkout — the 11th attempt is refused.
    // (The first ten redirect to the confirmation; the idempotency key
    // means they all resolve to the same single order.)
    expect($statuses[10])->toBe(429)
        ->and(Order::count())->toBe(1);
});

test('HTTP: cancelling through the endpoint honours the preparing cutoff', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'received']);

    // The endpoint needs the tracking credential: the phone number used
    // for the order (same as order tracking). No phone, no cancel.
    $this->postJson('/orders/'.$order->id.'/cancel', [
        'phone' => '03001234567',
        'reason' => 'Changed my mind',
    ])->assertOk();
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->fresh()->cancel_reason)->toBe('Changed my mind');
});

test('HTTP: cancelling with the wrong phone is forbidden', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'received']);

    $this->postJson('/orders/'.$order->id.'/cancel', [
        'phone' => '03009998888',
        'reason' => 'Not mine',
    ])->assertForbidden();
    expect($order->fresh()->status)->toBe(OrderStatus::Received);
});

test('HTTP: cancelling without any credential is forbidden', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'received']);

    $this->postJson('/orders/'.$order->id.'/cancel', ['reason' => 'Changed my mind'])
        ->assertForbidden();
    expect($order->fresh()->status)->toBe(OrderStatus::Received);
});

test('HTTP: cancelling once preparing has started is rejected', function (): void {
    $order = makeOrder(['channel' => 'online', 'status' => 'preparing']);

    $this->postJson('/orders/'.$order->id.'/cancel', [
        'phone' => '03001234567',
        'reason' => 'Too late',
    ])->assertStatus(422);
    expect($order->fresh()->status)->toBe(OrderStatus::Preparing);
});
