<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validating a promo code is a guest action (the cart page runs before
 * checkout), so there is no auth gate here — only shape validation.
 * The code itself is checked against the live promotion row, never
 * trusted from the client.
 */
class ValidatePromoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32'],
            'subtotal_minor' => ['required', 'integer', 'min:0', 'max:100000000'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
        ];
    }
}
