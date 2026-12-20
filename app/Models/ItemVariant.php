<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ItemVariant extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['item_id', 'name', 'price_minor', 'sort_order', 'is_available'];

    protected $casts = ['is_available' => 'boolean'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function scopeAvailable($query)
    {
        return $query->where('is_available', true);
    }
}
