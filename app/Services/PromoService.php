<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PromoRedemption;
use App\Models\Promotion;

/**
 * Promo codes are validated against the live promotion row, never against
 * a value the browser sent. A code is only "valid" for a specific
 * subtotal and (when logged in) a specific customer.
 */
final class PromoService
{
    /**
     * Returns the promotion when the code is usable for this subtotal,
     * otherwise null. Callers show one generic message — never which rule
     * failed — so codes cannot be probed.
     */
    public function findValid(string $code, int $subtotalMinor, ?Customer $customer): ?Promotion
    {
        $promotion = Promotion::query()
            ->whereRaw('UPPER(code) = ?', [mb_strtoupper(trim($code))])
            ->first();

        if ($promotion === null || ! $promotion->isLive()) {
            return null;
        }
        if ($promotion->minimum_order_minor !== null && $subtotalMinor < $promotion->minimum_order_minor) {
            return null;
        }
        if ($customer !== null && $promotion->per_customer_limit !== null) {
            $used = PromoRedemption::query()
                ->where('promotion_id', $promotion->id)
                ->where('customer_id', $customer->id)
                ->count();
            if ($used >= $promotion->per_customer_limit) {
                return null;
            }
        }

        return $promotion;
    }

    /**
     * Reason-aware validation for the POST /promo/validate endpoint.
     * findValid() stays generic (checkout must not leak which rule
     * failed); this method is only for the explicit validation
     * endpoint, where the caller needs a specific message.
     *
     * @return array{promotion: ?Promotion, reason: ?string} reason is
     *                                                       null on success, otherwise one of: unknown, not_live,
     *                                                       usage_limit, below_minimum, per_customer_limit.
     */
    public function validateWithReason(string $code, int $subtotalMinor, ?Customer $customer): array
    {
        $promotion = Promotion::query()
            ->whereRaw('UPPER(code) = ?', [mb_strtoupper(trim($code))])
            ->first();

        if ($promotion === null) {
            return ['promotion' => null, 'reason' => 'unknown'];
        }
        if (! $promotion->is_active || ($promotion->starts_at && now()->lt($promotion->starts_at))
            || ($promotion->ends_at && now()->gt($promotion->ends_at))) {
            return ['promotion' => $promotion, 'reason' => 'not_live'];
        }
        if ($promotion->usage_limit !== null && $promotion->usage_count >= $promotion->usage_limit) {
            return ['promotion' => $promotion, 'reason' => 'usage_limit'];
        }
        if ($promotion->minimum_order_minor !== null && $subtotalMinor < $promotion->minimum_order_minor) {
            return ['promotion' => $promotion, 'reason' => 'below_minimum'];
        }
        if ($customer !== null && $promotion->per_customer_limit !== null) {
            $used = PromoRedemption::query()
                ->where('promotion_id', $promotion->id)
                ->where('customer_id', $customer->id)
                ->count();
            if ($used >= $promotion->per_customer_limit) {
                return ['promotion' => $promotion, 'reason' => 'per_customer_limit'];
            }
        }

        return ['promotion' => $promotion, 'reason' => null];
    }

    public function discountFor(?Promotion $promotion, int $subtotalMinor): int
    {
        if ($promotion === null || $promotion->type === 'free_delivery') {
            return 0;
        }

        return $promotion->discountFor($subtotalMinor);
    }

    /** Records the redemption inside the order transaction (OrderService). */
    public function recordRedemption(Promotion $promotion, Order $order, ?Customer $customer, int $discountMinor): void
    {
        PromoRedemption::query()->create([
            'promotion_id' => $promotion->id,
            'order_id' => $order->id,
            'customer_id' => $customer?->id,
            'discount_minor' => $discountMinor,
        ]);
        $promotion->increment('usage_count');
    }
}
