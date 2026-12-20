<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared line-item rules for every POS / table / phone order entry point.
 * Prices are NOT accepted from the client — PosService re-prices every
 * line from the database. The request only describes choices.
 */
abstract class OrderLinesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    protected function lineRules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:30'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:20'],
            'lines.*.item_id' => ['nullable', 'integer', 'exists:items,id', 'required_without:lines.*.combo_id'],
            'lines.*.combo_id' => ['nullable', 'integer', 'exists:combos,id', 'required_without:lines.*.item_id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:item_variants,id'],
            'lines.*.addon_ids' => ['nullable', 'array', 'max:10'],
            'lines.*.addon_ids.*' => ['integer', 'exists:addons,id'],
            'lines.*.removed' => ['nullable', 'array', 'max:10'],
            'lines.*.removed.*' => ['string', 'max:60'],
            'lines.*.note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** Normalised lines for PosService::createOrder(). @return array<int, array<string, mixed>> */
    public function orderLines(): array
    {
        return collect($this->validated()['lines'])->map(fn (array $line): array => [
            'item_id' => $line['item_id'] ?? null,
            'combo_id' => $line['combo_id'] ?? null,
            'variant_id' => $line['variant_id'] ?? null,
            'qty' => (int) $line['qty'],
            'addon_ids' => $line['addon_ids'] ?? [],
            'removed' => $line['removed'] ?? [],
            'note' => $line['note'] ?? null,
        ])->all();
    }
}
