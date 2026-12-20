<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos;

class PosOrderRequest extends OrderLinesRequest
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
            'channel' => ['required', 'in:dine_in,counter,takeaway,phone'],
            'fulfillment' => ['required', 'in:dine_in,pickup,delivery'],
            'table_id' => ['nullable', 'integer', 'exists:tables,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'special_note' => ['nullable', 'string', 'max:500'],
            'scheduled_for' => ['nullable', 'date', 'after:now'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'payment_method' => ['nullable', 'in:cash,card'],
            'payment_amount_minor' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    /** @return array<string, mixed> */
    public function orderData(): array
    {
        $data = $this->validated();

        return [
            'branch_id' => $data['branch_id'],
            'channel' => $data['channel'],
            'fulfillment' => $data['fulfillment'],
            'table_id' => $data['table_id'] ?? null,
            'customer_id' => $data['customer_id'] ?? null,
            'customer_name' => $data['customer_name'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'delivery_address' => $data['delivery_address'] ?? null,
            'special_note' => $data['special_note'] ?? null,
            'scheduled_for' => $data['scheduled_for'] ?? null,
            'idempotency_key' => $data['idempotency_key'] ?? null,
            'lines' => $this->orderLines(),
        ];
    }
}
