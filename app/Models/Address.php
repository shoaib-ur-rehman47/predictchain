<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Address extends Model
{
    use HasFactory;

    protected $fillable = ['customer_id', 'label', 'address_line', 'area', 'city', 'latitude', 'longitude', 'is_default'];

    protected $casts = ['is_default' => 'boolean', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
