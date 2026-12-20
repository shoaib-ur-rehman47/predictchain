<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Addon;
use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemVariant;
use App\Models\Promotion;
use Illuminate\Support\Collection;

/**
 * Every price in the platform is computed here, in integer minor units
 * (paisa). Controllers, Livewire components and Blade never do money
 * maths and never trust a total sent by the browser — the checkout flow
 * re-prices the cart from the database before it writes an order.
 */
final class PricingService
{
    public function format(int $minor): string
    {
        $symbol = (string) config('predictchain.currency_symbol', 'Rs');
        $value = $minor / 100;

        return $symbol.' '.number_format($value, $value == floor($value) ? 0 : 2);
    }

    public function taxPercentFor(?Branch $branch): float
    {
        return $branch?->tax_percent !== null
            ? (float) $branch->tax_percent
            : (float) config('predictchain.tax_percent', 16.0);
    }

    public function serviceChargePercentFor(?Branch $branch): float
    {
        return $branch?->service_charge_percent !== null
            ? (float) $branch->service_charge_percent
            : (float) config('predictchain.service_charge_percent', 0.0);
    }

    /** Unit price of one configured item: variant price (absolute) plus add-ons. */
    public function lineUnitPrice(Item $item, ?ItemVariant $variant, Collection $addons): int
    {
        $base = $variant !== null ? $variant->price_minor : $item->base_price_minor;

        return $base + $addons->sum(fn (Addon $addon): int => $addon->price_minor);
    }

    public function lineTotal(Item $item, ?ItemVariant $variant, Collection $addons, int $quantity): int
    {
        return $this->lineUnitPrice($item, $variant, $addons) * $quantity;
    }

    public function subtotal(array $pricedLines): int
    {
        return array_sum(array_column($pricedLines, 'line_total_minor'));
    }

    /**
     * Full order maths. $pricedLines are CartService::pricedLines() rows.
     * Delivery is 0 for pickup; a live free-delivery promotion waives the
     * fee; the configured free-delivery threshold waives it too.
     *
     * @return array{subtotal_minor:int, discount_minor:int, service_charge_minor:int, tax_minor:int, delivery_fee_minor:int, total_minor:int}
     */
    public function totals(
        array $pricedLines,
        ?Branch $branch,
        ?Promotion $promotion,
        string $fulfillment,
        int $deliveryFeeMinor,
    ): array {
        $subtotal = $this->subtotal($pricedLines);
        $discount = 0;

        if ($promotion !== null && $promotion->type !== 'free_delivery') {
            $discount = $promotion->discountFor($subtotal);
        }

        $afterDiscount = max(0, $subtotal - $discount);
        $serviceCharge = (int) round($afterDiscount * $this->serviceChargePercentFor($branch) / 100);
        $taxable = $afterDiscount + $serviceCharge;
        $tax = (int) round($taxable * $this->taxPercentFor($branch) / 100);

        $deliveryFee = 0;
        if ($fulfillment === 'delivery') {
            $freeAbove = (int) config('predictchain.delivery.free_above_minor', 0);
            $freeByPromo = $promotion !== null && $promotion->type === 'free_delivery';
            $deliveryFee = ($freeByPromo || ($freeAbove > 0 && $afterDiscount >= $freeAbove))
                ? 0
                : $deliveryFeeMinor;
        }

        return [
            'subtotal_minor' => $subtotal,
            'discount_minor' => $discount,
            'service_charge_minor' => $serviceCharge,
            'tax_minor' => $tax,
            'delivery_fee_minor' => $deliveryFee,
            'total_minor' => $afterDiscount + $serviceCharge + $tax + $deliveryFee,
        ];
    }

    public function defaultDeliveryFeeMinor(): int
    {
        return (int) config('predictchain.delivery.default_fee_minor', 15000);
    }

    public function defaultMinimumOrderMinor(): int
    {
        return (int) config('predictchain.delivery.default_minimum_order_minor', 50000);
    }
}
