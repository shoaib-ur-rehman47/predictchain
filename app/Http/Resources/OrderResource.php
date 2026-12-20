<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Order;
use App\Services\PricingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public order representation (tracking API + confirmation page data).
 * The phone is masked: an order number alone must never expose it.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $pricing = app(PricingService::class);

        return [
            'order_number' => $this->order_number,
            'channel' => $this->channel->value,
            'fulfillment' => $this->fulfillment->value,
            'status' => $this->status->value,
            'branch' => $this->branch?->name,
            'customer_name' => $this->customer_name,
            'customer_phone_masked' => $this->customer_phone !== null
                ? '****'.substr($this->customer_phone, -3)
                : null,
            'delivery_address' => $this->delivery_address,
            'scheduled_for' => $this->scheduled_for?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'totals' => [
                'subtotal_minor' => $this->subtotal_minor,
                'tax_minor' => $this->tax_minor,
                'service_charge_minor' => $this->service_charge_minor,
                'discount_minor' => $this->discount_minor,
                'delivery_fee_minor' => $this->delivery_fee_minor,
                'total_minor' => $this->total_minor,
                'total' => $pricing->format($this->total_minor),
            ],
            'items' => $this->items->map(fn ($item) => [
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit_price_minor' => $item->unit_price_minor,
                'unit_price' => $pricing->format($item->unit_price_minor),
                'line_total_minor' => $item->line_total_minor,
                'addons' => $item->addons->map(fn ($addon) => [
                    'name' => $addon->name,
                    'price_minor' => $addon->price_minor,
                ])->all(),
                'removed_ingredients' => $item->removed_ingredients ?? [],
                'special_note' => $item->special_note,
            ])->all(),
            'timeline' => $this->statusHistory->map(fn ($row) => [
                'from_status' => $row->from_status,
                'to_status' => $row->to_status,
                'note' => $row->note,
                'at' => $row->created_at?->toIso8601String(),
            ])->all(),
        ];
    }
}
