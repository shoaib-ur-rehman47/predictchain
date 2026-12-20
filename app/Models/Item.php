<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Item extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['category_id', 'branch_id', 'name', 'slug', 'description', 'base_price_minor', 'cost_price_minor', 'is_available', 'is_featured', 'is_spicy', 'is_vegetarian', 'prep_time_minutes', 'sort_order', 'allergens', 'nutrition', 'dominant_color'];

    protected $casts = ['is_available' => 'boolean', 'is_featured' => 'boolean', 'is_spicy' => 'boolean', 'is_vegetarian' => 'boolean', 'allergens' => 'array', 'nutrition' => 'array'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ItemVariant::class)->orderBy('sort_order');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ItemImage::class);
    }

    public function addonGroups(): BelongsToMany
    {
        return $this->belongsToMany(AddonGroup::class, 'item_addon_group');
    }

    public function approvedImage(): ?ItemImage
    {
        return $this->images()->where('status', 'approved')->orderBy('angle')->first();
    }

    public function scopeAvailable($query)
    {
        return $query->where('is_available', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function priceInRupees(): float
    {
        return $this->base_price_minor / 100;
    }
}
