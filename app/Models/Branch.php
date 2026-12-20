<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'slug', 'phone', 'address', 'city', 'latitude', 'longitude', 'is_active', 'accepts_delivery', 'accepts_pickup', 'accepts_dine_in', 'tax_percent', 'service_charge_percent'];

    protected $casts = ['is_active' => 'boolean', 'accepts_delivery' => 'boolean', 'accepts_pickup' => 'boolean', 'accepts_dine_in' => 'boolean', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function deliveryZones(): HasMany
    {
        return $this->hasMany(DeliveryZone::class);
    }

    public function openingHours(): HasMany
    {
        return $this->hasMany(OpeningHour::class);
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class);
    }

    public function tables(): HasMany
    {
        return $this->hasMany(Table::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Live open/closed status from opening hours + holidays (Asia/Karachi). */
    public function isOpenNow(?\DateTimeInterface $at = null): bool
    {
        $at ??= now(config('predictchain.timezone'));
        if ($this->holidays()->whereDate('date', $at->format('Y-m-d'))->where('is_closed', true)->exists()) {
            return false;
        }
        $hours = $this->openingHours()->where('day_of_week', (int) $at->format('w'))->first();
        if (! $hours || $hours->is_closed) {
            return false;
        }
        $time = $at->format('H:i:s');

        return $time >= $hours->opens_at && $time <= $hours->closes_at;
    }
}
