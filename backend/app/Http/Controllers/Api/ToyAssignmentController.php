<?php

namespace App\Http\Controllers\Api;

use App\Enums\AssignmentStatus;
use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Models\CampaignRegistration;
use App\Models\InventoryBalance;
use App\Models\ToyAssignment;
use App\Services\InventoryService;
use App\Services\MunicipalRegistrationReview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ToyAssignmentController extends Controller
{
    public function index(Request $request, CampaignRegistration $registration)
    {
        $data = $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,100']]);

        return $registration->assignments()->with(['inventoryBalance.toy:id,name,sku', 'deliveryPoint:id,name', 'assigner:id,name', 'canceller:id,name'])
            ->orderByDesc('id')->paginate($data['per_page'] ?? 20);
    }

    public function options(Request $request, CampaignRegistration $registration)
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:180'], 'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = $this->compatibleBalances($registration)->with('toy:id,name,sku,recommended_age_min,recommended_age_max')
            ->whereDoesntHave('assignments', fn ($query) => $query->where('campaign_registration_id', $registration->id)
                ->whereIn('status', [AssignmentStatus::Reserved, AssignmentStatus::Delivered]));
        if (isset($data['search'])) {
            $term = '%'.$data['search'].'%';
            $query->whereHas('toy', fn ($toy) => $toy->where(fn ($toy) => $toy->whereLike('name', $term)->orWhereLike('sku', $term)));
        }

        return $query->orderBy('id')->paginate($data['per_page'] ?? 20);
    }

    public function store(Request $request, CampaignRegistration $registration, InventoryService $inventory)
    {
        $data = $request->validate([
            'toy_id' => ['required', 'integer', 'min:1'], 'delivery_point_id' => ['required', 'integer', 'min:1'],
        ]);
        $assignment = DB::transaction(function () use ($request, $registration, $inventory, $data): ToyAssignment {
            MunicipalRegistrationReview::lock();
            $record = CampaignRegistration::query()->lockForUpdate()->findOrFail($registration->id);
            if ((int) $data['delivery_point_id'] !== (int) $record->delivery_point_id) {
                throw ValidationException::withMessages(['delivery_point_id' => 'Selecciona el punto de entrega de la inscripción.']);
            }
            MunicipalRegistrationReview::assertEligible($record);
            $balance = $this->compatibleBalances($record)->where('toy_id', $data['toy_id'])->with('toy')->first();
            if (! $balance) {
                throw ValidationException::withMessages(['toy_id' => 'El juguete no es compatible o no tiene stock disponible en este punto.']);
            }

            return $inventory->reserve($request->user(), $record, $balance->toy);
        }, attempts: 3);

        return response()->json(['data' => $assignment->load('inventoryBalance.toy:id,name,sku', 'deliveryPoint:id,name')], 201);
    }

    public function cancel(Request $request, CampaignRegistration $registration, int $assignment, InventoryService $inventory)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $record = $registration->assignments()->findOrFail($assignment);

        return response()->json(['data' => $inventory->cancelReservation($request->user(), $record, $data['reason'])]);
    }

    private function compatibleBalances(CampaignRegistration $registration): Builder
    {
        $query = InventoryBalance::query()->where('delivery_point_id', $registration->delivery_point_id);
        if (! in_array($registration->status, [RegistrationStatus::Registered, RegistrationStatus::ToyAssigned], true)) {
            return $query->whereRaw('1 = 0');
        }
        $age = $registration->ageAtCampaignReference();

        return $query->whereColumn('on_hand_quantity', '>', 'reserved_quantity')
            ->whereRelation('deliveryPoint', 'is_active', true)
            ->whereHas('toy', fn ($toy) => $toy->where('is_active', true)
                ->where(fn ($toy) => $toy->whereNull('recommended_age_min')->orWhere('recommended_age_min', '<=', $age))
                ->where(fn ($toy) => $toy->whereNull('recommended_age_max')->orWhere('recommended_age_max', '>=', $age)));
    }
}
