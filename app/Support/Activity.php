<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\StaffNotification;
use Illuminate\Database\Eloquent\Model;

/** Writes the audit trail and in-app alerts. */
class Activity
{
    public static function log(string $action, ?Model $subject = null, ?string $summary = null, array $meta = []): void
    {
        ActivityLog::create([
            'hotel_id' => Tenant::id(),
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'summary' => $summary,
            'meta' => $meta ?: null,
            'ip' => request()?->ip(),
        ]);
    }

    /** Alert a role (or one user) inside the staff app. */
    public static function notify(string $title, ?string $body = null, ?string $url = null, ?string $role = null, ?int $userId = null): void
    {
        if (! Tenant::id()) {
            return;
        }
        StaffNotification::create([
            'hotel_id' => Tenant::id(), 'role' => $role, 'user_id' => $userId,
            'title' => $title, 'body' => $body, 'url' => $url,
        ]);
    }
}
