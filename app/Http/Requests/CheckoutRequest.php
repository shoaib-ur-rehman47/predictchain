<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Online checkout. The idempotency key is minted here when the browser
 * did not send one, so a double-submit or a retry can never create two
 * orders. Prices are NOT in this request — the server re-prices the cart.
 */
class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'idempotency_key' => $this->input('idempotency_key') ?: (string) Str::uuid(),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $methods = config('payment.methods', ['cod', 'card', 'jazzcash', 'easypaisa']);

        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'fulfillment' => ['required', 'string', Rule::in(['delivery', 'pickup'])],
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_phone' => ['required', 'string', 'max:20', 'regex:/^(\+92|0092|0)3\d{2}[- ]?\d{7}$/'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'address_line' => ['required_if:fulfillment,delivery', 'nullable', 'string', 'max:255'],
            'area' => ['required_if:fulfillment,delivery', 'nullable', 'string', 'max:100'],
            'city' => ['required_if:fulfillment,delivery', 'nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'scheduled_type' => ['required', 'string', Rule::in(['asap', 'later'])],
            'scheduled_for' => ['required_if:scheduled_type,later', 'nullable', 'date', 'after:now'],
            'payment_method' => ['required', 'string', Rule::in($methods)],
            'promo_code' => ['nullable', 'string', 'max:20'],
            'special_note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'customer_phone.regex' => 'Enter a valid Pakistani mobile number, e.g. 03001234567.',
            'address_line.required_if' => 'We need a delivery address for delivery orders.',
            'scheduled_for.required_if' => 'Pick a date and time for a scheduled order.',
        ];
    }
}
