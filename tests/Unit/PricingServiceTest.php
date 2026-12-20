<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| PricingService + Promotion + Money unit tests — written against the REAL
| classes in app/Services/PricingService.php, app/Models/Promotion.php
| and app/Support/Money.php (Slices 1-3).
|--------------------------------------------------------------------------
|
| Real API:
|   PricingService::format(int $minor): string
|   PricingService::taxPercentFor(?Branch): float        (branch value wins, else config)
|   PricingService::serviceChargePercentFor(?Branch): float
|   PricingService::lineUnitPrice(Item, ?ItemVariant, Collection $addons): int
|   PricingService::lineTotal(Item, ?ItemVariant, Collection $addons, int $qty): int
|   PricingService::subtotal(array $pricedLines): int   (sums 'line_total_minor')
|   PricingService::totals(array $pricedLines, ?Branch, ?Promotion,
|       string $fulfillment, int $deliveryFeeMinor): array
|       keys: subtotal_minor, discount_minor, service_charge_minor,
|       tax_minor, delivery_fee_minor, total_minor.
|       Tax is charged on (subtotal - discount + service charge).
|       Delivery is 0 for pickup, waived by a free_delivery promo or by
|       the configured free-delivery threshold.
|   Promotion::discountFor(int $subtotalMinor): int
|       percent: round(subtotal * value / 100), capped by max_discount_minor
|       and by the subtotal itself. fixed: value_minor, capped by subtotal.
|       free_delivery: 0. NOTE: discountFor() does NOT check isLive() or
|       minimum_order_minor — callers validate via PromoService::findValid().
|   Promotion::isLive(): bool — active + inside window + under usage limit.
|   Money::percentOf(int, float): int — round-half-up in minor units.
|   Money::formatMinor(int): string — "Rs 1,250.00".
|
| All money is integer minor units (PKR paisa); no float ever lands in a total.
*/

use App\Models\Addon;
use App\Models\AddonGroup;
use App\Models\Customer;
use App\Models\ItemVariant;
use App\Models\Promotion;
use App\Services\PricingService;
use App\Services\PromoService;
use App\Support\Money;
use Illuminate\Support\Collection;

function pricing(): PricingService
{
    return app(PricingService::class);
}

/** Priced-line rows exactly as CartService::pricedLines() returns them. */
function pricedLines(array $lines): array
{
    return array_map(fn (array $l): array => ['line_total_minor' => $l[0] * $l[1]], $lines);
}

test('line unit price uses the variant price when present and adds add-ons', function (): void {
    $item = makeItem(['base_price_minor' => 85000]);
    $variant = ItemVariant::create(['item_id' => $item->id, 'name' => 'Large', 'price_minor' => 105000, 'sort_order' => 1]);
    $addon = Addon::create(['addon_group_id' => AddonGroup::create(['name' => 'Extras'])->id, 'name' => 'Extra Cheese', 'price_minor' => 15000]);

    $addons = new Collection([$addon]);

    expect(pricing()->lineUnitPrice($item, null, new Collection))->toBe(85000)
        ->and(pricing()->lineUnitPrice($item, $variant, new Collection))->toBe(105000)
        ->and(pricing()->lineUnitPrice($item, $variant, $addons))->toBe(120000)
        ->and(pricing()->lineTotal($item, $variant, $addons, 2))->toBe(240000);
});

test('subtotal sums priced line totals', function (): void {
    expect(pricing()->subtotal(pricedLines([[85000, 2], [45000, 1]])))->toBe(215000)
        ->and(pricing()->subtotal([]))->toBe(0);
});

test('tax percent comes from the branch when set, else from config', function (): void {
    $branch = makeBranch(['tax_percent' => 5]);

    expect(pricing()->taxPercentFor($branch))->toBe(5.0)
        ->and(pricing()->taxPercentFor(null))->toBe(16.0)
        ->and(pricing()->serviceChargePercentFor($branch))->toBe(0.0);
});

test('full totals match the checkout arithmetic end to end', function (): void {
    $branch = makeOpenBranch(); // tax 16%, no service charge

    // 2 x Rs 850 burger + 1 x Rs 450 fries = Rs 2150 subtotal.
    // Tax 16% = Rs 344. Delivery Rs 150. Total Rs 2644.
    $result = pricing()->totals(
        pricedLines([[85000, 2], [45000, 1]]),
        $branch,
        null,
        'delivery',
        15000,
    );

    expect($result)->toBe([
        'subtotal_minor' => 215000,
        'discount_minor' => 0,
        'service_charge_minor' => 0,
        'tax_minor' => 34400,
        'delivery_fee_minor' => 15000,
        'total_minor' => 264400,
    ]);
});

test('totals with a percent promo tax the discounted subtotal', function (): void {
    $branch = makeOpenBranch();
    $promo = makePromotion(['code' => 'WELCOME10', 'type' => 'percent', 'value_minor' => 10]);

    // Subtotal Rs 1700, discount Rs 170, taxable Rs 1530, tax 16% = Rs 244.80,
    // delivery Rs 150. Total Rs 1924.80.
    $result = pricing()->totals(pricedLines([[85000, 2]]), $branch, $promo, 'delivery', 15000);

    expect($result['subtotal_minor'])->toBe(170000)
        ->and($result['discount_minor'])->toBe(17000)
        ->and($result['tax_minor'])->toBe(24480)
        ->and($result['delivery_fee_minor'])->toBe(15000)
        ->and($result['total_minor'])->toBe(192480);
});

test('totals charge tax on subtotal minus discount plus service charge', function (): void {
    $branch = makeBranch(['tax_percent' => 16, 'service_charge_percent' => 5]);

    // Subtotal Rs 1000, service 5% = Rs 50, taxable Rs 1050, tax 16% = Rs 168.
    // Pickup, so no delivery fee. Total Rs 1218.
    $result = pricing()->totals(pricedLines([[100000, 1]]), $branch, null, 'pickup', 0);

    expect($result['service_charge_minor'])->toBe(5000)
        ->and($result['tax_minor'])->toBe(16800)
        ->and($result['delivery_fee_minor'])->toBe(0)
        ->and($result['total_minor'])->toBe(121800)
        ->and(array_filter($result, fn ($v) => ! is_int($v)))->toBeEmpty();
});

test('totals waive delivery for pickup, free-delivery promos and the threshold', function (): void {
    $branch = makeOpenBranch();

    $freeDel = makePromotion(['code' => 'FREEDEL', 'type' => 'free_delivery', 'value_minor' => 0, 'minimum_order_minor' => 0]);

    expect(pricing()->totals(pricedLines([[85000, 2]]), $branch, null, 'pickup', 15000)['delivery_fee_minor'])->toBe(0)
        ->and(pricing()->totals(pricedLines([[85000, 2]]), $branch, $freeDel, 'delivery', 15000)['delivery_fee_minor'])->toBe(0)
        ->and(pricing()->totals(pricedLines([[85000, 2]]), $branch, null, 'delivery', 15000)['delivery_fee_minor'])->toBe(15000);

    config(['predictchain.delivery.free_above_minor' => 150000]);

    expect(pricing()->totals(pricedLines([[85000, 2]]), $branch, null, 'delivery', 15000)['delivery_fee_minor'])->toBe(0);
});

test('promotion discountFor applies percent, cap and subtotal cap', function (): void {
    $promo = new Promotion([
        'type' => 'percent', 'value_minor' => 10, 'max_discount_minor' => 30000,
        'minimum_order_minor' => 50000, 'is_active' => true,
    ]);

    expect($promo->discountFor(170000))->toBe(17000)
        // 10% of 500000 = 50000, capped at 30000.
        ->and($promo->discountFor(500000))->toBe(30000);

    $fixed = new Promotion(['type' => 'fixed', 'value_minor' => 20000, 'max_discount_minor' => null]);
    expect($fixed->discountFor(150000))->toBe(20000)
        // A Rs 200 discount on a Rs 150 order can never make the total negative.
        ->and($fixed->discountFor(15000))->toBe(15000);

    $freeDel = new Promotion(['type' => 'free_delivery', 'value_minor' => 0]);
    expect($freeDel->discountFor(200000))->toBe(0);
});

test('promotion isLive respects active flag, window and usage limit', function (): void {
    $live = makePromotion();
    $inactive = makePromotion(['code' => 'OFF1', 'is_active' => false]);
    $expired = makePromotion(['code' => 'OLD1', 'ends_at' => now()->subDay()]);
    $future = makePromotion(['code' => 'FUT1', 'starts_at' => now()->addDay()]);
    $exhausted = makePromotion(['code' => 'USED1', 'usage_limit' => 2, 'usage_count' => 2]);

    expect($live->isLive())->toBeTrue()
        ->and($inactive->isLive())->toBeFalse()
        ->and($expired->isLive())->toBeFalse()
        ->and($future->isLive())->toBeFalse()
        ->and($exhausted->isLive())->toBeFalse();
});

test('promo service validates code, minimum, window and per-customer limit', function (): void {
    $service = app(PromoService::class);
    $promo = makePromotion(['code' => 'WELCOME10', 'per_customer_limit' => 1]);
    $customer = Customer::create(['name' => 'Ayesha', 'phone' => '03001234567']);

    expect($service->findValid('welcome10', 170000, $customer))->not->toBeNull()
        ->and($service->findValid('WELCOME10', 49999, $customer))->toBeNull()
        ->and($service->findValid('NOPE', 170000, $customer))->toBeNull()
        ->and($service->discountFor($promo, 170000))->toBe(17000)
        ->and($service->discountFor(null, 170000))->toBe(0);

    $service->recordRedemption($promo, makeOrder(), $customer, 17000);

    expect($promo->fresh()->usage_count)->toBe(1)
        ->and($service->findValid('WELCOME10', 170000, $customer))->toBeNull(); // per-customer limit hit
});

test('money helpers never leak floats into totals', function (): void {
    expect(Money::percentOf(33333, 16.0))->toBe(5333) // 5333.28 rounds down
        ->and(Money::percentOf(10, 5.0))->toBe(1) // 0.5 rounds half-up
        ->and(Money::formatMinor(125000))->toBe('Rs 1,250.00')
        ->and(Money::formatMinor(-5000))->toBe('-Rs 50.00')
        ->and(Money::toMajorString(212200))->toBe('2122.00')
        ->and(pricing()->format(85000))->toBe('Rs 850')
        ->and(pricing()->format(85550))->toBe('Rs 855.50');
});

test('default delivery fee and minimum come from config', function (): void {
    expect(pricing()->defaultDeliveryFeeMinor())->toBe(15000)
        ->and(pricing()->defaultMinimumOrderMinor())->toBe(50000);
});
