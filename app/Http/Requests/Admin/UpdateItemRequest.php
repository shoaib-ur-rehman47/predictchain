<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

final class UpdateItemRequest extends StoreItemRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item !== null && ($this->user()?->can('update', $item) ?? false);
    }
}
