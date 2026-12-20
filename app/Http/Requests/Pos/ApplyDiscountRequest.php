<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class ApplyDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('pos.use');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'percent' => ['required', 'numeric', 'min:0', 'max:100'],
            // Manager PIN, required only when the percent is above the
            // no-PIN limit (config/predictchain.php). Checked in the service.
            'manager_pin' => ['nullable', 'string', 'size:4'],
        ];
    }
}
