<?php

namespace App\Http\Controllers\Api;

use App\Enums\AssignmentStatus;
use App\Enums\DeliveryStatus;
use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Delivery;
use App\Models\DeliveryAuthorization;
use App\Models\DeliveryPoint;
use App\Models\Guardian;
use App\Models\Organization;
use App\Rules\HasVisibleSignature;
use App\Services\DeliveryAuthorizationService;
use App\Services\DeliveryService;
use App\Services\MunicipalRegistrationReview;
use App\Services\RutProtectionService;
use App\Support\IdCardScan;
use App\Support\PickupQr;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeliveryWorkflowController extends Controller
{
    public function pending(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:32'], 'delivery_point_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = $this->pendingQuery()->select(['id', 'code', 'campaign_id', 'delivery_point_id', 'child_id', 'status'])
            ->with(['deliveryPoint:id,name,address', 'deliveryPoint.schedules', 'child:id,first_name,last_name,second_last_name', 'child.guardians' => fn ($query) => $query->where('guardians.is_active', true)->whereNull('child_guardians.ended_at')->where('child_guardians.authorized_to_collect', true)->select(['guardians.id', 'guardians.first_name', 'guardians.last_name', 'guardians.second_last_name']), 'assignments' => fn ($query) => $query
                ->select(['id', 'campaign_registration_id', 'inventory_balance_id', 'quantity'])
                ->where('status', AssignmentStatus::Reserved)->with('inventoryBalance.toy:id,name,sku')]);
        if (isset($filters['search'])) {
            $query->whereLike('code', '%'.$filters['search'].'%');
        }
        if ($request->user()->isPointDeliverer()) {
            $query->where('delivery_point_id', $request->user()->delivery_point_id);
        }
        if (isset($filters['delivery_point_id'])) {
            $query->where('delivery_point_id', $filters['delivery_point_id']);
        }

        return $query->orderByDesc('id')->paginate($filters['per_page'] ?? 20)
            ->through(fn (CampaignRegistration $entry): array => [
                'id' => $entry->id, 'code' => $entry->code, 'status' => $entry->status,
                'delivery_point' => $entry->deliveryPoint->only(['id', 'name', 'address']), 'assignments' => $entry->assignments,
                'pickup' => $entry->pickupDetails(),
                'child_name' => trim($entry->child->first_name.' '.$entry->child->last_name.' '.$entry->child->second_last_name),
                'guardians' => $entry->child->guardians->map(fn (Guardian $guardian) => trim($guardian->first_name.' '.$guardian->last_name.' '.$guardian->second_last_name)),
            ]);
    }

    public function summary(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor->isPointDeliverer(), 403);
        $point = DeliveryPoint::query()->with(['schedules'])->findOrFail($actor->delivery_point_id);
        $names = Campaign::query()->whereIn('id', $point->schedules->pluck('campaign_id'))
            ->whereIn('status', ['open', 'closed'])->pluck('name', 'id');

        return response()->json(['data' => [
            'name' => $point->name,
            'address' => $point->address,
            'schedules' => $point->schedules->filter(fn ($schedule) => $names->has($schedule->campaign_id))->map(
                fn ($schedule) => $schedule->publicDetails() + ['campaign' => $names[$schedule->campaign_id]],
            )->values(),
            'pending' => $this->pendingQuery()->where('delivery_point_id', $point->id)->count(),
            'completed' => Delivery::query()->where('status', DeliveryStatus::Delivered)
                ->whereHas('registration', fn ($query) => $query->where('delivery_point_id', $point->id))->count(),
        ]], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function lookup(Request $request, RutProtectionService $rut)
    {
        $data = $request->validate([
            'code' => ['required_without:qr', 'prohibits:qr', 'string', 'max:32'],
            'qr' => ['required_without:code', 'prohibits:code', 'string', 'max:485'],
            'recipient_rut' => ['nullable', 'string', 'max:20'],
        ]);
        if (isset($data['qr'])) {
            abort_unless($request->user()->isPointDeliverer(), 403);
        }
        $staff = $request->user()->can('campaign_registrations.view') || $request->user()->isPointDeliverer();
        if (! $staff) {
            abort_unless(filled($data['recipient_rut'] ?? null), 404);
            $hash = $rut->lookupHash($data['recipient_rut']);
        }
        $query = $staff ? CampaignRegistration::query() : $this->pendingQuery();
        if ($request->user()->isPointDeliverer()) {
            $query->where('delivery_point_id', $request->user()->delivery_point_id);
        }
        if (isset($data['qr'])) {
            $reference = PickupQr::resolve($data['qr']);
            abort_unless($reference, 404, 'No se encontró una inscripción disponible en este punto.');
            $registration = $query->with('deliveryPoint.schedules')
                ->whereKey($reference['registration'])
                ->where('campaign_id', $reference['campaign'])
                ->whereHas('campaign', fn ($campaign) => $campaign->whereIn('status', ['open', 'closed']))
                ->first();
            abort_unless($registration, 404, 'No se encontró una inscripción disponible en este punto.');
        } else {
            $registration = $query->with('deliveryPoint.schedules')->where('code', strtoupper(trim($data['code'])))->firstOrFail();
        }
        $guardians = $this->guardians($registration);
        if (! $staff) {
            $guardians->where('guardians.rut_hmac', $hash);
        }
        $guardianOptions = $guardians->get(['guardians.id', 'first_name', 'last_name', 'second_last_name', 'without_run'])
            ->map(fn (Guardian $guardian) => [
                'id' => $guardian->id, 'name' => $staff ? trim($guardian->first_name.' '.$guardian->last_name.' '.$guardian->second_last_name) : 'Apoderado verificado',
                'without_run' => $guardian->without_run,
            ]);
        abort_if(! $staff && $guardianOptions->isEmpty(), 404);

        $assignments = $registration->assignments()->where('status', AssignmentStatus::Reserved)->with('inventoryBalance.toy:id,name')->get();

        $validReservation = $assignments->isNotEmpty() && $assignments->groupBy('inventory_balance_id')->every(function ($group): bool {
            $balance = $group->first()->inventoryBalance;
            $quantity = $group->sum('quantity');

            return $balance && $balance->on_hand_quantity >= $quantity && $balance->reserved_quantity >= $quantity;
        });
        $validationBlock = MunicipalRegistrationReview::blockReason($registration);
        if (isset($data['qr']) && $registration->validation_status !== 'validated') {
            $validationBlock ??= 'La inscripción requiere validación municipal.';
        }

        return response()->json(['data' => [
            'id' => $registration->id, 'code' => $registration->code,
            'delivery_point' => $registration->deliveryPoint->only(['id', 'name']),
            'child_name' => trim($registration->child->first_name.' '.$registration->child->last_name.' '.$registration->child->second_last_name),
            'toys' => $assignments
                ->map(fn ($assignment) => $assignment->inventoryBalance->toy->name.' × '.$assignment->quantity),
            'guardians' => $guardianOptions,
            'status' => $registration->status->value,
            'ready' => $registration->status === RegistrationStatus::ToyAssigned && $validReservation && $guardianOptions->isNotEmpty()
                && $validationBlock === null,
            'validation_block' => $validationBlock,
            'pickup' => $registration->pickupDetails(),
            // CR-07: juntas de vecinos cuyo representante puede firmar un retiro subsidiario.
            'subsidiary_organizations' => $staff ? Organization::query()->where('is_active', true)->where('type', 'junta_vecinos')
                ->where(fn ($query) => $query->whereKey($registration->organization_id)->orWhere('sector_id', $registration->deliveryPoint->sector_id))
                ->orderBy('name')->get(['id', 'name']) : [],
        ]], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, CampaignRegistration $registration, DeliveryService $delivery)
    {
        $data = $request->validate([
            'recipient_type' => ['required', Rule::in(['apoderado', 'retiro_subsidiario'])],
            'recipient_id' => ['required_if:recipient_type,apoderado', 'prohibited_if:recipient_type,retiro_subsidiario', 'integer', 'min:1'],
            'recipient_rut' => ['required_if:recipient_type,apoderado', 'prohibited_if:recipient_type,retiro_subsidiario', 'string', 'max:20'],
            'code' => ['prohibited'],
            'signature' => ['bail', 'required', 'file', 'image', 'mimes:jpeg,png', 'max:5120', 'dimensions:max_width=2048,max_height=2048', new HasVisibleSignature],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
            // CR-06: código leído de la cédula (QR o PDF417).
            'id_scan_format' => ['nullable', 'required_with:id_scan_payload', Rule::in(IdCardScan::FORMATS)],
            'id_scan_payload' => ['nullable', 'required_with:id_scan_format', 'string', 'max:2048'],
            // CR-07: retiro subsidiario por el representante de la junta de vecinos.
            'subsidiary_justification' => ['required_if:recipient_type,retiro_subsidiario', 'prohibited_unless:recipient_type,retiro_subsidiario', 'string', 'min:15', 'max:1000'],
            'representative_name' => ['required_if:recipient_type,retiro_subsidiario', 'prohibited_unless:recipient_type,retiro_subsidiario', 'string', 'max:200'],
            'representative_rut' => ['required_if:recipient_type,retiro_subsidiario', 'prohibited_unless:recipient_type,retiro_subsidiario', 'string', 'max:20'],
            'representative_organization_id' => ['required_if:recipient_type,retiro_subsidiario', 'prohibited_unless:recipient_type,retiro_subsidiario', 'integer', 'min:1'],
        ]);
        abort_unless($request->user()->canDeliverAt($registration->delivery_point_id), 404);
        $subsidiary = $data['recipient_type'] === 'retiro_subsidiario';
        $recipient = $subsidiary ? null : $this->guardians($registration)->findOrFail($data['recipient_id']);
        $idScan = isset($data['id_scan_format']) ? ['format' => $data['id_scan_format'], 'payload' => $data['id_scan_payload']] : null;
        $receipt = $delivery->deliver($request->user(), $registration, $recipient, $data['signature'], null, $data['recipient_rut'] ?? null, $data['photo'] ?? null, $idScan, $subsidiary ? [
            'justification' => $data['subsidiary_justification'], 'name' => $data['representative_name'],
            'rut' => $data['representative_rut'], 'organization_id' => (int) $data['representative_organization_id'],
        ] : null);

        return response()->json(['data' => ['delivery_id' => $receipt->delivery_id]], 201, ['Cache-Control' => 'private, no-store']);
    }

    public function history(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:32'], 'status' => ['sometimes', Rule::enum(DeliveryStatus::class)],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = Delivery::query()->select([
            'id', 'campaign_registration_id', 'status', 'delivered_by', 'delivered_at', 'voided_at', 'voided_by', 'void_approved_by', 'void_reason',
        ])
            ->with(['registration:id,code,delivery_point_id', 'registration.deliveryPoint:id,name', 'responsibleUser:id,name', 'receipt:delivery_id,child_name_snapshot,recipient_name_snapshot,items_snapshot']);
        if ($request->user()->isPointDeliverer()) {
            $query->whereHas('registration', fn ($query) => $query->where('delivery_point_id', $request->user()->delivery_point_id))
                ->where('status', DeliveryStatus::Delivered);
        } elseif (! $request->user()->can('deliveries.receipts.view')) {
            $query->where('delivered_by', $request->user()->id);
        }
        if (isset($filters['search'])) {
            $query->whereHas('registration', fn ($query) => $query->whereLike('code', '%'.$filters['search'].'%'));
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->orderByDesc('id')->paginate($filters['per_page'] ?? 20);
    }

    public function authorizations(Request $request, CampaignRegistration $registration)
    {
        $data = $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,100']]);

        return $registration->authorizations()->orderByDesc('id')->paginate($data['per_page'] ?? 20)
            ->through(fn (DeliveryAuthorization $authorization) => $authorization->toArray() + [
                'expired' => $authorization->hasExpired(),
            ]);
    }

    public function authorizeThirdParty(Request $request, CampaignRegistration $registration, DeliveryAuthorizationService $service)
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['codigo_unico', 'presencial'])],
            'guardian_id' => ['required', 'integer', 'min:1'],
            'authorized_person_name' => ['required', 'string', 'max:200'],
            'authorized_person_rut' => ['required', 'string', 'max:20'],
            'documentation_reference' => ['required_if:method,presencial', 'nullable', 'string', 'max:500'],
        ]);
        $guardian = Guardian::query()->findOrFail($data['guardian_id']);
        $args = [$request->user(), $registration, $guardian, $data['authorized_person_name'], $data['authorized_person_rut']];
        $result = $data['method'] === 'codigo_unico'
            ? $service->issueCode(...$args)
            : ['authorization' => $service->documentInPerson(...[...$args, $data['documentation_reference']])];

        return response()->json(['data' => $result], 201, ['Cache-Control' => 'private, no-store']);
    }

    public function revoke(Request $request, CampaignRegistration $registration, int $authorization, DeliveryAuthorizationService $service)
    {
        $service->revoke($request->user(), $registration, $registration->authorizations()->findOrFail($authorization));

        return response()->noContent();
    }

    private function pendingQuery(): Builder
    {
        return CampaignRegistration::query()->where('status', RegistrationStatus::ToyAssigned)
            ->whereRelation('assignments', 'status', AssignmentStatus::Reserved)
            ->whereHas('child.guardians', fn ($query) => $query->where('guardians.is_active', true)
                ->whereNull('child_guardians.ended_at')->where('child_guardians.authorized_to_collect', true));
    }

    private function guardians(CampaignRegistration $registration)
    {
        return $registration->child->guardians()->where('guardians.is_active', true)
            ->wherePivotNull('ended_at')->wherePivot('authorized_to_collect', true);
    }
}
