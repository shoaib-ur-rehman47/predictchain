<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Promotion;
use App\Services\ActivityLogService;

/** Discount rules are money: every change to value, cap or window is audited. */
final class PromotionObserver
{
    public function __construct(private readonly ActivityLogService $logs) {}

    public function updated(Promotion $promotion): void
    {
        foreach (['type', 'value_minor', 'max_discount_minor', 'minimum_order_minor', 'usage_limit', 'starts_at', 'ends_at', 'is_active'] as $field) {
            if ($promotion->wasChanged($field)) {
                $this->logs->logFieldChange($promotion, $field, $promotion->getOriginal($field), $promotion->getAttribute($field));
            }
        }
    }

    public function created(Promotion $promotion): void
    {
        $this->logs->log('promotions.created', $promotion, ['code' => $promotion->code, 'type' => $promotion->type]);
    }
}
