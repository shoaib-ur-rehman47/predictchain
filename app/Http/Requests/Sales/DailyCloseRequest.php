<?php

declare(strict_types=1);

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;

class DailyCloseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('pos.use');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'counted_cash_minor' => ['required', 'integer', 'min:0'],
            'close_note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
