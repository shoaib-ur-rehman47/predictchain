<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Single entry point for the audit log. Observers call this; controllers
 * and Livewire components call it directly for money actions (voids,
 * refunds, manual discounts) that no model event covers.
 */
final class ActivityLogService
{
    public function log(
        string $action,
        ?Model $subject = null,
        array $changes = [],
        ?string $description = null,
        ?int $userId = null,
    ): ActivityLog {
        return ActivityLog::create([
            'user_id' => $userId ?? Auth::id(),
            'action' => $action,
            'subject_type' => $subject !== null ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'changes' => $changes === [] ? null : $changes,
            'description' => $description,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }

    /** Log a field change with explicit old/new values (price changes etc.). */
    public function logFieldChange(Model $subject, string $field, mixed $old, mixed $new, ?int $userId = null): ActivityLog
    {
        return $this->log(
            action: $subject->getTable().'.'.$field.'.changed',
            subject: $subject,
            changes: ['field' => $field, 'old' => $old, 'new' => $new],
            description: ucfirst($field)." changed from {$this->display($old)} to {$this->display($new)}.",
            userId: $userId,
        );
    }

    private function display(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }
        if ($value === null) {
            return 'empty';
        }
        if (is_array($value)) {
            return json_encode($value) ?: '';
        }

        return (string) $value;
    }
}
