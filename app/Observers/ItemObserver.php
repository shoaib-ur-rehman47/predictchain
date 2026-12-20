<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Item;
use App\Services\ActivityLogService;

/** Price, cost and availability changes are money — they are always audited. */
final class ItemObserver
{
    public function __construct(private readonly ActivityLogService $logs) {}

    public function updated(Item $item): void
    {
        foreach (['base_price_minor', 'cost_price_minor', 'is_available', 'is_featured'] as $field) {
            if ($item->wasChanged($field)) {
                $this->logs->logFieldChange($item, $field, $item->getOriginal($field), $item->getAttribute($field));
            }
        }
    }

    public function created(Item $item): void
    {
        $this->logs->log('items.created', $item, ['name' => $item->name, 'price_minor' => $item->base_price_minor]);
    }

    public function deleted(Item $item): void
    {
        $this->logs->log('items.deleted', $item, ['name' => $item->name]);
    }
}
