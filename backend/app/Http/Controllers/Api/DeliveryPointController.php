<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\DeliveryPoint;
use App\Models\DeliverySchedule;
use App\Services\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeliveryPointController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'campaign_id' => ['sometimes', 'integer', 'exists:campaigns,id'],
            'include_unscheduled' => ['sometimes', 'boolean'],
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'], 'search' => ['nullable', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'], 'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = DeliveryPoint::query()->with('sector:id,code,name,is_active')->withCount('campaignRegistrations')->orderBy('name');
        $query->with('schedules');
        if (isset($filters['campaign_id']) && ! ($filters['include_unscheduled'] ?? false)) {
            $query->whereHas('schedules', fn ($query) => $query->where('campaign_id', $filters['campaign_id']));
        }

        foreach (['sector_id', 'is_active'] as $field) {
            if (array_key_exists($field, $filters)) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['search'])) {
            $search = mb_strtolower(addcslashes($filters['search'], '%_\\'));
            $query->where(fn ($builder) => $builder->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(code) LIKE ?', ["%{$search}%"]));
        }

        return $query->paginate($filters['per_page'] ?? 15);
    }

    public function store(Request $request, ActivityLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'sector_id' => ['required', 'integer', Rule::exists('sectors', 'id')->where('is_active', true)],
            'code' => ['required', 'string', 'max:40', 'unique:delivery_points,code'],
            'name' => ['required', 'string', 'max:160'], 'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $schedule = $this->scheduleInput($request);
        $point = $this->savePoint(function () use ($request, $audit, $data, $schedule) {
            $campaign = Campaign::query()->lockForUpdate()->findOrFail($schedule['campaign_id']);
            $this->validateName($data['sector_id'], $data['name']);
            $point = DeliveryPoint::query()->create($data);
            $this->saveSchedule($request, $point, $campaign, $schedule, $audit);
            $audit->record('delivery_point.created', $request->user(), $point, ['sector_id' => (int) $point->sector_id]);

            return $point;
        });

        return response()->json(['data' => $point->load(['sector:id,code,name,is_active', 'schedules'])], JsonResponse::HTTP_CREATED);
    }

    public function show(DeliveryPoint $deliveryPoint): JsonResponse
    {
        return response()->json(['data' => $deliveryPoint->load(['sector:id,code,name,is_active', 'schedules'])->loadCount('campaignRegistrations')]);
    }

    public function update(Request $request, DeliveryPoint $deliveryPoint, ActivityLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'sector_id' => ['sometimes', 'required', 'integer', Rule::exists('sectors', 'id')->where('is_active', true)],
            'code' => ['sometimes', 'required', 'string', 'max:40', Rule::unique('delivery_points', 'code')->ignore($deliveryPoint->id)],
            'name' => ['sometimes', 'required', 'string', 'max:160'], 'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $schedule = $request->has('schedule') ? $this->scheduleInput($request) : null;
        $this->savePoint(function () use ($request, $deliveryPoint, $audit, $data, $schedule) {
            $campaign = $schedule ? Campaign::query()->lockForUpdate()->findOrFail($schedule['campaign_id']) : null;
            $point = DeliveryPoint::query()->lockForUpdate()->findOrFail($deliveryPoint->id);
            $point->fill($data);
            if ($point->isDirty(['sector_id', 'name'])) {
                $this->validateName($point->sector_id, $point->name, $point->id);
            }
            $point->save();
            if ($campaign) {
                $this->saveSchedule($request, $point, $campaign, $schedule, $audit);
            }
            if ($data !== []) {
                $audit->record('delivery_point.updated', $request->user(), $point, ['fields' => array_keys($data)]);
            }
        });

        return response()->json(['data' => $deliveryPoint->refresh()->load(['sector:id,code,name,is_active', 'schedules'])]);
    }

    private const DUPLICATE_NAME = 'Ya existe un punto de entrega con este nombre en el sector seleccionado.';

    private function validateName(int $sector, string $name, ?int $except = null): void
    {
        $exists = DeliveryPoint::query()->where('sector_id', $sector)->where('name', $name)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => self::DUPLICATE_NAME]);
        }
    }

    private function savePoint(callable $callback): mixed
    {
        try {
            return DB::transaction($callback, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $detail = $exception->errorInfo[2] ?? '';
            if (str_contains($detail, '"delivery_points_sector_id_name_unique"')) {
                throw ValidationException::withMessages(['name' => self::DUPLICATE_NAME]);
            }
            if (str_contains($detail, '"delivery_points_code_unique"')) {
                throw ValidationException::withMessages(['code' => 'Ya existe un punto de entrega con este código.']);
            }

            throw $exception;
        }
    }

    public function scheduleImpact(DeliveryPoint $deliveryPoint, Campaign $campaign): JsonResponse
    {
        return response()->json(['data' => ['pending_count' => $this->pendingCount($deliveryPoint, $campaign)]]);
    }

    private function pendingCount(DeliveryPoint $point, Campaign $campaign): int
    {
        return $point->campaignRegistrations()->where('campaign_id', $campaign->id)
            ->whereIn('status', ['registrado', 'juguete_asignado'])->count();
    }

    private function scheduleInput(Request $request): array
    {
        return $request->validate([
            'schedule' => ['required', 'array'],
            'schedule.campaign_id' => ['required', 'integer', 'exists:campaigns,id'],
            'schedule.delivery_date' => ['required', 'date_format:Y-m-d'],
            'schedule.starts_at' => ['required', 'date_format:H:i'],
            'schedule.ends_at' => ['required', 'date_format:H:i', 'after:schedule.starts_at'],
            'schedule.confirmed_pending_count' => ['sometimes', 'integer', 'min:0'],
        ])['schedule'];
    }

    private function saveSchedule(Request $request, DeliveryPoint $point, Campaign $campaign, array $values, ActivityLogger $audit): void
    {
        if (! DeliverySchedule::dateAllowed($campaign, $values['delivery_date'])) {
            throw ValidationException::withMessages(['schedule.delivery_date' => 'La fecha de entrega debe estar dentro de las fechas de la campaña.']);
        }

        $schedule = $point->schedules()->firstOrNew(['campaign_id' => $campaign->id]);
        $schedule->fill(array_intersect_key($values, array_flip(['delivery_date', 'starts_at', 'ends_at'])));
        foreach (['starts_at', 'ends_at'] as $field) {
            $schedule->{$field} .= ':00';
        }
        if (! $schedule->isDirty()) {
            return;
        }

        $pending = $this->pendingCount($point, $campaign);
        if ($pending > 0 && ($values['confirmed_pending_count'] ?? null) != $pending) {
            throw ValidationException::withMessages(['schedule' => 'La cantidad de inscripciones pendientes cambió. Revisa el impacto y vuelve a confirmar.']);
        }
        $schedule->save();
        $audit->record('delivery_point.schedule_changed', $request->user(), $point, ['campaign_id' => $campaign->id, 'pending_count' => $pending]);
    }

    public function destroy(Request $request, DeliveryPoint $deliveryPoint, ActivityLogger $audit): JsonResponse
    {
        if ($deliveryPoint->campaignRegistrations()->exists() || $deliveryPoint->inventoryBalances()->exists() || $deliveryPoint->purchaseReceipts()->exists() || $deliveryPoint->schedules()->exists()) {
            return response()->json(['message' => 'No se puede eliminar un punto de entrega con operaciones relacionadas.'], JsonResponse::HTTP_CONFLICT);
        }
        $audit->record('delivery_point.deleted', $request->user(), $deliveryPoint);
        $deliveryPoint->delete();

        return response()->json([], JsonResponse::HTTP_NO_CONTENT);
    }
}
