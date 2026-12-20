<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Offline-sync payload (see resources/js/pos-offline.js). Each queued
 * entry carries the client-generated UUID the browser used as the
 * idempotency key, so a retried sync can never create the order twice.
 */
class PosSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('pos.use');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'queued' => ['required', 'array', 'min:1', 'max:50'],
            'queued.*.client_uuid' => ['required', 'string', 'max:64'],
            'queued.*.channel' => ['required', 'in:dine_in,counter,takeaway,phone'],
            'queued.*.fulfillment' => ['required', 'in:dine_in,pickup,delivery'],
            'queued.*.table_id' => ['nullable', 'integer', 'exists:tables,id'],
            'queued.*.customer_name' => ['nullable', 'string', 'max:120'],
            'queued.*.customer_phone' => ['nullable', 'string', 'max:20'],
            'queued.*.special_note' => ['nullable', 'string', 'max:500'],
            'queued.*.created_at_client' => ['nullable', 'date'],
            'queued.*.lines' => ['required', 'array', 'min:1', 'max:30'],
            'queued.*.lines.*.qty' => ['required', 'integer', 'min:1', 'max:20'],
            'queued.*.lines.*.item_id' => ['nullable', 'integer', 'exists:items,id'],
            'queued.*.lines.*.combo_id' => ['nullable', 'integer', 'exists:combos,id'],
            'queued.*.lines.*.variant_id' => ['nullable', 'integer', 'exists:item_variants,id'],
            'queued.*.lines.*.addon_ids' => ['nullable', 'array'],
            'queued.*.lines.*.addon_ids.*' => ['integer', 'exists:addons,id'],
            'queued.*.lines.*.note' => ['nullable', 'string', 'max:200'],
        ];
    }
}
