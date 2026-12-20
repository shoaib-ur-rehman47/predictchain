<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Setting;
use App\Services\ActivityLogService;

/** Settings changes are audited. Encrypted values are never written to the log. */
final class SettingObserver
{
    public function __construct(private readonly ActivityLogService $logs) {}

    public function updated(Setting $setting): void
    {
        if (! $setting->wasChanged('value')) {
            return;
        }

        $this->logs->log(
            'settings.changed',
            $setting,
            ['key' => $setting->key, 'old' => $setting->is_encrypted ? '[encrypted]' : $setting->getOriginal('value'), 'new' => $setting->is_encrypted ? '[encrypted]' : $setting->value],
            "Setting {$setting->key} changed.",
        );
    }

    public function created(Setting $setting): void
    {
        $this->logs->log('settings.created', $setting, ['key' => $setting->key]);
    }
}
