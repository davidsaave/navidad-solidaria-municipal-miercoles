<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\ActivityEventCatalog;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'event' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $logs = ActivityLog::query()
            ->with('actor:id,name')
            ->when($filters['event'] ?? null, fn ($query, $event) => $query->where('event', $event))
            ->latest('created_at')
            ->paginate($filters['per_page'] ?? 25);

        $logs->getCollection()->transform(fn (ActivityLog $log): array => [
            'id' => $log->id,
            'actor_user_id' => $log->actor_user_id,
            'actor_name' => $log->actor?->name,
            'event' => $log->event,
            'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id,
            'metadata' => ActivityEventCatalog::sanitize($log->event, $log->metadata ?? []),
            'created_at' => $log->created_at,
        ]);

        return $logs;
    }
}
