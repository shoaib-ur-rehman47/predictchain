<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Promotion extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['code', 'name', 'type', 'value_minor', 'max_discount_minor', 'minimum_order_minor', 'usage_limit', 'usage_count', 'per_customer_limit', 'starts_at', 'ends_at', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function redemptions(): HasMany
    {
        return $this->hasMany(PromoRedemption::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function isLive(): bool
    {
        if (! $this->is_active) {
            return false;
        }
        $now = now();
        if ($this->starts_at && $now->lt($this->starts_at)) {
            return false;
        }
        if ($this->ends_at && $now->gt($this->ends_at)) {
            return false;
        }
        if ($this->usage_limit !== null && $this->usage_count >= $this->usage_limit) {
            return false;
        }

        return true;
    }

    /** Discount in minor units for a given subtotal. value_minor holds a percent for type=percent. */
    public function discountFor(int $subtotalMinor): int
    {
        if ($this->type === 'percent') {
            $discount = (int) round($subtotalMinor * $this->value_minor / 100);
        } elseif ($this->type === 'fixed') {
            $discount = $this->value_minor;
        } else {
            $discount = 0; // free_delivery is handled as a delivery-fee waiver
        }
        if ($this->max_discount_minor !== null) {
            $discount = min($discount, $this->max_discount_minor);
        }

        return min($discount, $subtotalMinor);
    }
}
