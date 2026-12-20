<?php

declare(strict_types=1);

namespace App\Http\Requests\Sales;

use App\Http\Requests\Pos\OrderLinesRequest;

class PhoneOrderRequest extends OrderLinesRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('pos.use');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge($this->lineRules(), [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'fulfillment' => ['required', 'in:pickup,delivery'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', 'max:20'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'special_note' => ['nullable', 'string', 'max:500'],
            'scheduled_for' => ['nullable', 'date', 'after:now'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);
    }

    /** @return array<string, mixed> */
    public function orderData(): array
    {
        $data = $this->validated();

        return [
            'branch_id' => $data['branch_id'],
            'channel' => 'phone',
            'fulfillment' => $data['fulfillment'],
            'customer_name' => $data['customer_name'],
            'customer_phone' => $data['customer_phone'],
            'delivery_address' => $data['delivery_address'] ?? null,
            'special_note' => $data['special_note'] ?? null,
            'scheduled_for' => $data['scheduled_for'] ?? null,
            'idempotency_key' => $data['idempotency_key'] ?? null,
            'lines' => $this->orderLines(),
        ];
    }
}
