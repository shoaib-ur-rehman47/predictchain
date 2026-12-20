<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('staff.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['admin', 'sales', 'kitchen', 'rider'])],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'pin' => ['nullable', 'string', 'size:4'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'is_active' => ['boolean'],
        ];
    }
}
