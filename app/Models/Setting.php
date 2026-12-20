<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use HasFactory;

    protected $fillable = ['key', 'value', 'is_encrypted', 'group'];

    protected $casts = ['is_encrypted' => 'boolean'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();
        if (! $setting) {
            return $default;
        }

        return $setting->is_encrypted ? decrypt($setting->value) : $setting->value;
    }

    public static function set(string $key, mixed $value, bool $encrypted = false, string $group = 'general'): static
    {
        Cache::forget('setting:'.$key);

        return static::updateOrCreate(['key' => $key], [
            'value' => $encrypted ? encrypt((string) $value) : (string) $value,
            'is_encrypted' => $encrypted,
            'group' => $group,
        ]);
    }

    /** All settings in one array, decrypted where needed (admin only). */
    public static function allAsArray(): array
    {
        $out = [];
        foreach (static::all() as $setting) {
            $out[$setting->key] = $setting->is_encrypted ? decrypt($setting->value) : $setting->value;
        }

        return $out;
    }
}
