<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ActivityEventCatalog;

class ActivityLogger
{
    public function record(string $event, ?User $actor = null, ?object $subject = null, array $metadata = []): void
    {
        ActivityLog::query()->create([
            'actor_user_id' => $actor?->getKey(),
            'event' => $event,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'metadata' => ActivityEventCatalog::sanitize($event, $metadata),
        ]);
    }
}
