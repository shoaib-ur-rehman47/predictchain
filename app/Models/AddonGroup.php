<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AddonGroup extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'min_select', 'max_select', 'is_required'];

    protected $casts = ['is_required' => 'boolean'];

    public function addons(): HasMany
    {
        return $this->hasMany(Addon::class);
    }

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(Item::class, 'item_addon_group');
    }
}
