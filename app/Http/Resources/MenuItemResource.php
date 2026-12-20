<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Item;
use App\Services\PricingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public menu item. Cost price is never exposed — it is not even read
 * here. The image URL is the approved Media Library image, or the
 * placeholder when the item has no approved image yet.
 *
 * @mixin Item
 */
class MenuItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $pricing = app(PricingService::class);
        $image = $this->images->where('status', 'approved')->sortBy('angle')->first();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'price_minor' => $this->base_price_minor,
            'price' => $pricing->format($this->base_price_minor),
            'category' => $this->category ? [
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ] : null,
            'is_vegetarian' => $this->is_vegetarian,
            'is_spicy' => $this->is_spicy,
            'is_featured' => $this->is_featured,
            'prep_time_minutes' => $this->prep_time_minutes,
            'allergens' => $this->allergens ?? [],
            'nutrition' => $this->nutrition ?? [],
            'dominant_color' => $this->dominant_color,
            'image_url' => $image?->getFirstMediaUrl('image') ?: asset('images/placeholder.svg'),
            'variants' => $this->variants->map(fn ($variant) => [
                'id' => $variant->id,
                'name' => $variant->name,
                'price_minor' => $variant->price_minor,
                'price' => $pricing->format($variant->price_minor),
            ])->all(),
            'addon_groups' => $this->addonGroups->map(fn ($group) => [
                'id' => $group->id,
                'name' => $group->name,
                'min_select' => $group->min_select,
                'max_select' => $group->max_select,
                'is_required' => $group->is_required,
                'addons' => $group->addons->map(fn ($addon) => [
                    'id' => $addon->id,
                    'name' => $addon->name,
                    'price_minor' => $addon->price_minor,
                    'price' => $pricing->format($addon->price_minor),
                ])->all(),
            ])->all(),
        ];
    }
}
