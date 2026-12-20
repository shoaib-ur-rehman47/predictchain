<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Combo extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'slug', 'description', 'price_minor', 'cost_price_minor', 'is_available', 'is_featured', 'starts_at', 'ends_at', 'sort_order'];

    protected $casts = ['is_available' => 'boolean', 'is_featured' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function comboItems(): HasMany
    {
        return $this->hasMany(ComboItem::class);
    }

    public function scopeAvailable($query)
    {
        return $query->where('is_available', true);
    }

    public function isLive(): bool
    {
        if (! $this->is_available) {
            return false;
        }
        $now = now();
        if ($this->starts_at && $now->lt($this->starts_at)) {
            return false;
        }
        if ($this->ends_at && $now->gt($this->ends_at)) {
            return false;
        }

        return true;
    }
}
