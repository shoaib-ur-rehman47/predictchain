<?php

declare(strict_types=1);

namespace App\Http\Requests\Sales;

use App\Http\Requests\Pos\OrderLinesRequest;

/** Guest QR table order: no login, tied to the table by its token. */
class TableOrderRequest extends OrderLinesRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge($this->lineRules(), [
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'special_note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);
    }
}
