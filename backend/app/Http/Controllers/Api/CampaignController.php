<?php

namespace App\Http\Controllers\Api;

use App\Enums\CampaignStatus;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\DeliverySchedule;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CampaignController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'year' => ['nullable', 'integer', 'between:2000,9999'],
            'status' => ['nullable', Rule::in(array_column(CampaignStatus::cases(), 'value'))],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Campaign::query()->withCount('registrations')->orderByDesc('year');
        if (! empty($filters['search'])) {
            $search = mb_strtolower(addcslashes($filters['search'], '%_\\'));
            $query->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"]);
        }
        foreach (['year', 'status'] as $field) {
            if (array_key_exists($field, $filters)) {
                $query->where($field, $filters[$field]);
            }
        }

        return $query->paginate($filters['per_page'] ?? 15);
    }

    public function store(Request $request, ActivityLogger $audit): JsonResponse
    {
        $data = $this->validated($request);
        $campaign = Campaign::query()->create($data + ['status' => CampaignStatus::Draft, 'created_by' => $request->user()->id]);
        $audit->record('campaign.created', $request->user(), $campaign, ['year' => (int) $campaign->year]);

        return response()->json(['data' => $campaign], JsonResponse::HTTP_CREATED);
    }

    public function show(Campaign $campaign): JsonResponse
    {
        return response()->json(['data' => $campaign->loadCount('registrations')]);
    }

    public function update(Request $request, Campaign $campaign, ActivityLogger $audit): JsonResponse
    {
        $data = $this->validated($request, $campaign);
        if ($data === []) {
            throw ValidationException::withMessages(['campaign' => 'Indica al menos un campo para actualizar.']);
        }
        $effectiveStart = $data['starts_on'] ?? $campaign->starts_on;
        $effectiveEnd = $data['ends_on'] ?? $campaign->ends_on;
        if ($effectiveStart && $effectiveEnd && Carbon::parse($effectiveEnd)->lt(Carbon::parse($effectiveStart))) {
            throw ValidationException::withMessages(['ends_on' => 'La fecha de término no puede ser anterior al inicio.']);
        }
        if (isset($data['year']) && (int) $data['year'] !== (int) $campaign->year && $campaign->registrations()->exists()) {
            throw ValidationException::withMessages(['year' => 'No se puede cambiar el año de una campaña con inscripciones.']);
        }
        DB::transaction(function () use (&$campaign, $data, $request, $audit): void {
            $campaign = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $campaign->fill($data);
            if ($campaign->starts_on && $campaign->ends_on && $campaign->ends_on->lt($campaign->starts_on)) {
                throw ValidationException::withMessages(['ends_on' => 'La fecha de término no puede ser anterior al inicio.']);
            }
            $schedules = DeliverySchedule::query()->where('campaign_id', $campaign->id);
            if ($schedules->exists() && $schedules->pluck('delivery_date')->contains(fn ($date) => ! DeliverySchedule::dateAllowed($campaign, $date))) {
                throw ValidationException::withMessages(['ends_on' => 'El cambio dejaría una programación existente fuera de las fechas de campaña.']);
            }
            $campaign->save();
            $audit->record('campaign.updated', $request->user(), $campaign, ['fields' => array_keys($data)]);
        }, attempts: 3);

        return response()->json(['data' => $campaign->refresh()]);
    }

    public function updateStatus(Request $request, Campaign $campaign, ActivityLogger $audit): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_column(CampaignStatus::cases(), 'value'))]]);
        $next = CampaignStatus::from($data['status']);
        $transitions = [
            CampaignStatus::Draft->value => [CampaignStatus::Open],
            CampaignStatus::Open->value => [CampaignStatus::Closed],
            CampaignStatus::Closed->value => [CampaignStatus::Archived],
            CampaignStatus::Archived->value => [],
        ];
        if (! in_array($next, $transitions[$campaign->status->value], true)) {
            throw ValidationException::withMessages(['status' => 'La transición de estado no está permitida.']);
        }
        if ($next === CampaignStatus::Open && (! $campaign->starts_on || ! $campaign->ends_on || $campaign->ends_on->lt($campaign->starts_on))) {
            throw ValidationException::withMessages(['status' => 'Define fechas válidas antes de abrir la campaña.']);
        }
        $previous = $campaign->status->value;
        $campaign->update(['status' => $next]);
        $audit->record('campaign.status_changed', $request->user(), $campaign, ['from' => $previous, 'to' => $next->value]);

        return response()->json(['data' => $campaign->refresh()]);
    }

    public function destroy(Campaign $campaign, ActivityLogger $audit, Request $request): JsonResponse
    {
        if ($campaign->registrations()->exists() || $campaign->purchases()->exists() || DeliverySchedule::query()->where('campaign_id', $campaign->id)->exists()) {
            return response()->json(['message' => 'No se puede eliminar una campaña con operaciones relacionadas.'], JsonResponse::HTTP_CONFLICT);
        }
        $audit->record('campaign.deleted', $request->user(), $campaign, ['year' => (int) $campaign->year]);
        $campaign->delete();

        return response()->json([], JsonResponse::HTTP_NO_CONTENT);
    }

    private function validated(Request $request, ?Campaign $campaign = null): array
    {
        return $request->validate([
            'name' => [$campaign ? 'sometimes' : 'required', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'year' => [$campaign ? 'sometimes' : 'required', 'required', 'integer', 'between:2000,9999', Rule::unique('campaigns', 'year')->ignore($campaign?->id)],
            'starts_on' => ['sometimes', 'nullable', 'date'],
            'ends_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_on'],
        ]);
    }
}
