<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\ActivityEventCatalog;
use App\Support\AuditEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** CR-08: consulta de auditoría de solo lectura; no existen rutas para editar ni borrar registros. */
class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'event' => ['nullable', 'string', 'max:120'],
            'critical' => ['nullable', 'boolean'],
            'actor_user_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $zone = 'America/Santiago';

        $logs = ActivityLog::query()
            ->with('actor:id,name')
            ->when($filters['event'] ?? null, fn ($query, $event) => $query->where('event', $event))
            ->when($request->boolean('critical'), fn ($query) => $query->whereIn('event', AuditEvents::CRITICAL))
            ->when($filters['actor_user_id'] ?? null, fn ($query, $actor) => $query->where('actor_user_id', $actor))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=', Carbon::parse($from, $zone)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<', Carbon::parse($to, $zone)->addDay()->startOfDay()))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 25);

        $logs->getCollection()->transform(fn (ActivityLog $log): array => [
            'id' => $log->id,
            'actor_user_id' => $log->actor_user_id,
            'actor_name' => $log->actor?->name,
            'event' => $log->event,
            'label' => AuditEvents::label($log->event),
            'critical' => in_array($log->event, AuditEvents::CRITICAL, true),
            'subject_type' => $log->subject_type ? class_basename($log->subject_type) : null,
            'subject_id' => $log->subject_id,
            'metadata' => ActivityEventCatalog::sanitize($log->event, $log->metadata ?? []),
            'created_at' => $log->created_at,
        ]);

        return $logs;
    }

    public function events(): JsonResponse
    {
        return response()->json(['data' => collect(AuditEvents::LABELS)
            ->map(fn (string $label, string $event): array => ['event' => $event, 'label' => $label, 'critical' => in_array($event, AuditEvents::CRITICAL, true)])
            ->sortBy('label')->values()]);
    }
}
