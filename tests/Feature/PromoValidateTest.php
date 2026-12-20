<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\PromoRedemption;

/*
| POST /promo/validate — validates a code against a cart subtotal
| without placing an order. A bad code is a clean 422 with a specific
| reason, never a 500, and validating never records a redemption.
*/

test('a valid percent code returns the discount in minor units', function (): void {
    $promo = makePromotion(['code' => 'SAVE10', 'type' => 'percent', 'value_minor' => 10, 'max_discount_minor' => 30000, 'minimum_order_minor' => 50000]);

    $response = $this->postJson('/promo/validate', ['code' => 'save10', 'subtotal_minor' => 170000]);

    $response->assertOk()
        ->assertJson([
            'valid' => true,
            'code' => 'SAVE10',
            'name' => $promo->name,
            'type' => 'percent',
            'discount_minor' => 17000,
            'free_delivery' => false,
            'minimum_order_minor' => 50000,
        ]);

    expect(PromoRedemption::query()->count())->toBe(0);
});

test('a free-delivery code reports zero discount and free delivery', function (): void {
    makePromotion(['code' => 'FREEDEL', 'type' => 'free_delivery', 'value_minor' => 0, 'minimum_order_minor' => 0]);

    $this->postJson('/promo/validate', ['code' => 'FREEDEL', 'subtotal_minor' => 100000])
        ->assertOk()
        ->assertJson(['valid' => true, 'type' => 'free_delivery', 'discount_minor' => 0, 'free_delivery' => true]);
});

test('an unknown code returns 422 with reason unknown', function (): void {
    $this->postJson('/promo/validate', ['code' => 'NOPE99', 'subtotal_minor' => 170000])
        ->assertUnprocessable()
        ->assertJson(['valid' => false, 'reason' => 'unknown']);
});

test('an expired code returns 422 with reason not_live', function (): void {
    makePromotion(['code' => 'OLDDEAL', 'ends_at' => now()->subDay()]);

    $this->postJson('/promo/validate', ['code' => 'OLDDEAL', 'subtotal_minor' => 170000])
        ->assertUnprocessable()
        ->assertJson(['valid' => false, 'reason' => 'not_live']);
});

test('an inactive code returns 422 with reason not_live', function (): void {
    makePromotion(['code' => 'OFFDEAL', 'is_active' => false]);

    $this->postJson('/promo/validate', ['code' => 'OFFDEAL', 'subtotal_minor' => 170000])
        ->assertUnprocessable()
        ->assertJson(['valid' => false, 'reason' => 'not_live']);
});

test('a code below its minimum order returns 422 with reason below_minimum', function (): void {
    makePromotion(['code' => 'BIG10', 'minimum_order_minor' => 200000]);

    $this->postJson('/promo/validate', ['code' => 'BIG10', 'subtotal_minor' => 170000])
        ->assertUnprocessable()
        ->assertJson(['valid' => false, 'reason' => 'below_minimum']);
});

test('a code that hit its usage limit returns 422 with reason usage_limit', function (): void {
    makePromotion(['code' => 'ONCE', 'usage_limit' => 1, 'usage_count' => 1]);

    $this->postJson('/promo/validate', ['code' => 'ONCE', 'subtotal_minor' => 170000])
        ->assertUnprocessable()
        ->assertJson(['valid' => false, 'reason' => 'usage_limit']);
});

test('a code over the per-customer limit returns 422 with reason per_customer_limit', function (): void {
    $promo = makePromotion(['code' => 'MINE1', 'per_customer_limit' => 1]);
    $customer = Customer::create(['name' => 'Promo Customer', 'phone' => '03009998888', 'is_blocked' => false]);
    $order = makeOrder(['customer_id' => $customer->id]);
    PromoRedemption::create(['promotion_id' => $promo->id, 'order_id' => $order->id, 'customer_id' => $customer->id, 'discount_minor' => 17000]);

    $this->postJson('/promo/validate', ['code' => 'MINE1', 'subtotal_minor' => 170000, 'customer_phone' => '03009998888'])
        ->assertUnprocessable()
        ->assertJson(['valid' => false, 'reason' => 'per_customer_limit']);
});

test('a missing code or subtotal fails validation, not the promo lookup', function (): void {
    $this->postJson('/promo/validate', ['subtotal_minor' => 170000])->assertUnprocessable();
    $this->postJson('/promo/validate', ['code' => 'SAVE10'])->assertUnprocessable();
});
