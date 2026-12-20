<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;

final class StoreItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Item::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'exists:categories,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'base_price_minor' => ['required', 'integer', 'min:0', 'max:100000000'],
            'cost_price_minor' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'is_available' => ['boolean'],
            'is_featured' => ['boolean'],
            'is_spicy' => ['boolean'],
            'is_vegetarian' => ['boolean'],
            'prep_time_minutes' => ['integer', 'min:1', 'max:180'],
            'sort_order' => ['integer', 'min:0'],
            'allergens' => ['nullable', 'array'],
            'allergens.*' => ['string', 'max:60'],
            'nutrition' => ['nullable', 'array'],
            'nutrition.calories' => ['nullable', 'integer', 'min:0'],
            'nutrition.protein_g' => ['nullable', 'numeric', 'min:0'],
            'nutrition.carbs_g' => ['nullable', 'numeric', 'min:0'],
            'nutrition.fat_g' => ['nullable', 'numeric', 'min:0'],
            'addon_group_ids' => ['nullable', 'array'],
            'addon_group_ids.*' => ['exists:addon_groups,id'],
            'variants' => ['nullable', 'array'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:60'],
            'variants.*.price_minor' => ['required_with:variants', 'integer', 'min:0'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'base_price_minor' => $this->toMinor($this->input('base_price')),
            'cost_price_minor' => $this->input('cost_price') !== null ? $this->toMinor($this->input('cost_price')) : null,
        ]);
    }

    private function toMinor(mixed $rupees): ?int
    {
        if ($rupees === null || $rupees === '') {
            return null;
        }

        return (int) round((float) $rupees * 100);
    }
}
