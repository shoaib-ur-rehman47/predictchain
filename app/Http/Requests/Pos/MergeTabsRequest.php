<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class MergeTabsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('pos.use');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from_order_id' => ['required', 'integer', 'exists:orders,id'],
        ];
    }
}
