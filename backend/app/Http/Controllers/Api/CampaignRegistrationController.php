<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\Guardian;
use App\Models\InventoryBalance;
use App\Models\Organization;
use App\Models\Sector;
use App\Models\User;
use App\Services\CampaignRegistrationService;
use App\Services\ChildGuardianService;
use App\Services\ChildRegistrationService;
use App\Services\GuardianRegistrationService;
use App\Services\InventoryService;
use App\Services\MunicipalRegistrationReview;
use App\Services\RutProtectionService;
use App\Support\PickupQr;
use App\Support\RoleNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CampaignRegistrationController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'campaign_id' => ['nullable', 'integer', 'exists:campaigns,id'],
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'delivery_point_id' => ['nullable', 'integer', 'exists:delivery_points,id'],
            'status' => ['nullable', Rule::in(['registrado', 'juguete_asignado', 'entregado', 'anulado'])],
            'search' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = $this->baseQuery();
        if (isset($filters['campaign_id'])) {
            $query->where('campaign_id', $filters['campaign_id']);
        }
        if (isset($filters['sector_id'])) {
            $query->whereHas('deliveryPoint', fn (Builder $builder) => $builder->where('sector_id', $filters['sector_id']));
        }
        foreach (['delivery_point_id', 'status'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['search'])) {
            $search = mb_strtolower(addcslashes($filters['search'], '%_\\'));
            $query->where(function (Builder $builder) use ($search): void {
                $builder->whereRaw('LOWER(code) LIKE ?', ["%{$search}%"])
                    ->orWhereHas('child', fn (Builder $child) => $child->whereRaw('LOWER(first_name) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(second_last_name) LIKE ?', ["%{$search}%"]));
            });
        }
        $page = $query->orderByDesc('registered_at')->paginate($filters['per_page'] ?? 15);
        $page->getCollection()->transform(fn (CampaignRegistration $registration): array => $this->serialize($registration));

        return $page;
    }

    public function availableToys(Request $request): JsonResponse
    {
        $data = $request->validate([
            'delivery_point_id' => ['required', 'integer', 'min:1'],
            'age' => ['required', 'integer', 'between:0,10'],
        ]);

        return response()->json(['data' => InventoryBalance::query()
            ->availableForAge((int) $data['delivery_point_id'], (int) $data['age'])
            ->with('toy:id,name,sku')->orderBy('toy_id')
            ->get(['id', 'toy_id', 'on_hand_quantity', 'reserved_quantity'])]);
    }

    public function portalAvailableToys(Request $request): JsonResponse
    {
        $data = $request->validate([
            'delivery_point_id' => ['required', 'integer', 'min:1'],
            'campaign_id' => ['required', 'integer', 'min:1'],
            'organization_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $point = DeliveryPoint::query()->where('is_active', true)
            ->whereHas('sector', fn (Builder $query) => $query->where('is_active', true))
            ->whereHas('schedules', fn (Builder $query) => $query->where('campaign_id', $data['campaign_id']))
            ->findOrFail($data['delivery_point_id']);
        $this->registrationOrganization($request->user(), [
            'organization_id' => $data['organization_id'] ?? null,
            'child' => ['sector_id' => $point->sector_id],
        ], true);
        Campaign::query()->where('status', 'open')->findOrFail($data['campaign_id']);

        return $this->availableToys($request);
    }

    public function store(
        Request $request,
        ChildRegistrationService $children,
        GuardianRegistrationService $guardians,
        ChildGuardianService $links,
        CampaignRegistrationService $registrations,
        MunicipalRegistrationReview $review,
        InventoryService $inventory,
    ): JsonResponse {
        $data = $request->validate([
            'campaign_id' => ['required', 'integer', 'exists:campaigns,id'],
            'delivery_point_id' => ['required', 'integer', 'exists:delivery_points,id'],
            'organization_id' => ['nullable', 'integer', 'min:1'],
            'toy_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'child.first_name' => ['required', 'string', 'max:100'],
            'child.last_name' => ['required', 'string', 'max:100'],
            'child.second_last_name' => ['nullable', 'string', 'max:100'],
            'child.birth_date' => ['required', 'date', 'before_or_equal:today'],
            'child.rut' => ['nullable', 'string', 'max:20'],
            'child.sex' => ['nullable', Rule::in(['F', 'M'])],
            'child.address' => ['nullable', 'string', 'max:255'],
            'child.sector_id' => ['required', 'integer', Rule::exists('sectors', 'id')->where('is_active', true)],
            'child.observations' => ['nullable', 'string', 'max:2000'],
            'guardian.first_name' => ['required', 'string', 'max:100'],
            'guardian.last_name' => ['required', 'string', 'max:100'],
            'guardian.second_last_name' => ['nullable', 'string', 'max:100'],
            'guardian.rut' => ['required', 'string', 'max:20'],
            'guardian.phone' => ['nullable', 'string', 'max:40'],
            'guardian.email' => ['nullable', 'email:rfc', 'max:254'],
            'relationship' => ['required', 'string', 'max:40'],
            'is_primary' => ['sometimes', 'boolean'],
            'authorized_to_collect' => ['sometimes', 'boolean'],
            'duplicate_resolution' => ['sometimes', Rule::in(['new_record', 'use_existing'])],
            'canonical_child_id' => ['required_if:duplicate_resolution,use_existing', 'nullable', 'integer'],
            'duplicate_candidates_reviewed' => ['required_if:duplicate_resolution,new_record', 'nullable', 'array', 'max:10'],
            'duplicate_candidates_reviewed.*' => ['integer', 'distinct'],
        ]);
        $actor = $request->user();
        $portal = $request->routeIs('portal.registration.store');
        if (isset($data['toy_id']) && ! $portal) {
            abort_unless($actor->can('inventory.manage'), 403);
        }

        return DB::transaction(function () use ($actor, $data, $portal, $children, $guardians, $links, $registrations, $review, $inventory): JsonResponse {
            MunicipalRegistrationReview::lock();
            $actor = User::query()->whereNull('deleted_at')->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->canSignIn(), 403);
            $organization = $this->registrationOrganization($actor, $data, $portal);
            $matches = $review->nameMatches($data['child']);
            $candidateChildren = $portal && empty($data['child']['rut']) ? collect() : $children->potentialDuplicates($actor, $data['child'], $portal);
            $foreignCandidate = $portal && $candidateChildren->contains(function (Child $child) use ($actor, $organization): bool {
                if ((int) $child->created_by !== (int) $actor->id) {
                    return true;
                }

                return $organization && ! CampaignRegistration::query()->where('child_id', $child->id)
                    ->where('organization_id', $organization->id)->exists();
            });
            $exact = $portal && ! empty($data['child']['rut']) ? $candidateChildren->first() : null;
            $sameAuthorizedChild = $exact && ! $foreignCandidate
                && $exact->birth_date->toDateString() === $data['child']['birth_date']
                && $exact->mayMatchName($data['child']['first_name'], $data['child']['last_name'], $data['child']['second_last_name'] ?? null);
            if ($foreignCandidate || ($exact && ! $sameAuthorizedChild)) {
                return response()->json(['message' => 'La postulación requiere revisión por un funcionario autorizado.'], 409);
            }
            $candidateIds = $candidateChildren->pluck('id')->all();
            $resolution = $sameAuthorizedChild ? 'use_existing' : ($data['duplicate_resolution'] ?? null);
            $canonicalId = $sameAuthorizedChild ? $exact->id : (int) ($data['canonical_child_id'] ?? 0);

            if ($candidateIds !== [] && $resolution === null) {
                return response()->json([
                    'code' => 'DUPLICATE_REVIEW_REQUIRED',
                    'message' => 'Revisa las posibles coincidencias antes de confirmar la inscripción.',
                    'data' => $candidateChildren->map(fn (Child $child): array => $this->candidate($child))->values(),
                ], JsonResponse::HTTP_CONFLICT);
            }
            if ($candidateIds === [] && $resolution !== null) {
                return response()->json(['message' => 'La revisión de duplicados ya no coincide con los registros actuales. Repite la búsqueda.'], JsonResponse::HTTP_CONFLICT);
            }
            if ($resolution === 'new_record' && $candidateIds !== []) {
                $reviewedIds = array_map('intval', $data['duplicate_candidates_reviewed'] ?? []);
                sort($reviewedIds);
                $expectedIds = $candidateIds;
                sort($expectedIds);
                if ($reviewedIds !== $expectedIds) {
                    return response()->json(['message' => 'Confirma la revisión de todas las coincidencias mostradas.'], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
                }
            }
            if ($resolution === 'use_existing' && ! in_array($canonicalId, $candidateIds, true)) {
                return response()->json(['message' => 'El niño seleccionado no pertenece a las coincidencias vigentes.'], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
            }

            if ($resolution === 'use_existing') {
                $child = $candidateChildren->firstWhere('id', $canonicalId);
            } else {
                $child = $children->create($actor, $data['child'], $portal, municipalReview: true);
            }

            $guardian = $guardians->findOrCreateForRegistration($actor, $data['guardian'], $portal);
            if (! $child->currentGuardians()->whereKey($guardian->id)->exists()) {
                $links->link($actor, $child, $guardian, [
                    'relationship' => $data['relationship'],
                    'is_primary' => $data['is_primary'] ?? false,
                    'authorized_to_collect' => $data['authorized_to_collect'] ?? false,
                ], $portal);
            }
            $registration = $registrations->register(
                $actor,
                Campaign::query()->findOrFail($data['campaign_id']),
                $child,
                DeliveryPoint::query()->findOrFail($data['delivery_point_id']),
                $portal,
                $organization,
            );
            $review->attach($registration, $matches);
            if (isset($data['toy_id'])) {
                $balance = InventoryBalance::query()
                    ->availableForAge($registration->delivery_point_id, $registration->ageAtCampaignReference())
                    ->where('toy_id', $data['toy_id'])->with('toy')->first();
                if (! $balance) {
                    throw ValidationException::withMessages(['toy_id' => 'El juguete no es compatible o ya no tiene stock disponible en este punto.']);
                }

                $inventory->reserve($actor, $registration, $balance->toy, duringRegistration: true, portal: $portal);
            }

            return response()->json(['data' => $portal ? $this->portalDetails($registration->load(['child', 'campaign', 'deliveryPoint.sector', 'deliveryPoint.schedules', 'latestRejectionRequest'])) : $this->serialize($this->baseQuery()->findOrFail($registration->id))], JsonResponse::HTTP_CREATED);
        }, attempts: 3);
    }

    public function portalOptions(Request $request): JsonResponse
    {
        $actor = $request->user();
        $restricted = $actor->requiresOrganizationForRegistration();
        $organizations = $restricted ? $actor->authorizedOrganizations()->where('is_active', true)
            ->whereHas('sector', fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('name')->get(['id', 'name', 'sector_id']) : collect();
        $territories = $organizations->pluck('sector_id')->unique();

        return response()->json([
            'organization_required' => $restricted,
            'organizations' => $organizations,
            'campaigns' => Campaign::query()->where('status', 'open')->orderByDesc('year')->get(['id', 'name', 'starts_on', 'ends_on']),
            'sectors' => Sector::query()->where('is_active', true)->when($restricted, fn (Builder $query) => $query->whereIn('id', $territories))->orderBy('name')->get(['id', 'name']),
            'points' => DeliveryPoint::query()
                ->when($restricted, fn (Builder $query) => $query->whereIn('sector_id', $territories))
                ->whereHas('sector', fn (Builder $sector) => $sector->where('is_active', true))
                ->with('schedules')->orderBy('name')->get(['id', 'name', 'sector_id', 'address', 'is_active']),
        ]);
    }

    public function portalSearch(Request $request, RutProtectionService $rut): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['code', 'child_rut', 'guardian_rut', 'name'])],
            'value' => ['required', 'string', 'min:3', 'max:100'],
        ]);
        $value = trim($data['value']);
        $query = CampaignRegistration::query()->visibleInPortal($request->user())
            ->select('campaign_registrations.*')
            ->addSelect(['portal_observation' => DB::table('municipal_registration_decisions')
                ->whereColumn('campaign_registration_id', 'campaign_registrations.id')
                ->where('decision', 'observed')->latest('id')->limit(1)->select('reason')])
            ->with(['child', 'campaign', 'deliveryPoint.sector', 'deliveryPoint.schedules', 'latestRejectionRequest', 'organization:id,name']);
        match ($data['type']) {
            'code' => $query->where('code', mb_strtoupper($value)),
            'child_rut' => $query->whereHas('child', fn (Builder $child) => $child->where('rut_hmac', $rut->lookupHash($value))),
            'guardian_rut' => $query->whereHas('child.currentGuardians', fn (Builder $guardian) => $guardian->where('guardians.rut_hmac', $rut->lookupHash($value))),
            'name' => $query->whereHas('child', fn (Builder $child) => $child->whereRaw(
                "strpos(lower(concat_ws(' ', first_name, last_name, second_last_name)), ?) > 0",
                [mb_strtolower($value)]
            )),
        };

        $entries = $query->orderByDesc('registered_at')->orderByDesc('id')->limit(30)->get();
        $unresolved = CampaignRegistration::query()->whereKey($entries->modelKeys())
            ->withUnresolvedMunicipalMatches()->pluck('id')->flip();

        return response()->json(['data' => $entries
            ->map(fn (CampaignRegistration $entry) => $this->portalDetails($entry, $unresolved->has($entry->id)))],
            headers: ['Cache-Control' => 'private, no-store']);
    }

    public function show(CampaignRegistration $campaignRegistration): JsonResponse
    {
        return response()->json(['data' => $this->serialize($this->baseQuery()->findOrFail($campaignRegistration->id))]);
    }

    public function showByCode(string $code): JsonResponse
    {
        $registration = $this->baseQuery()->where('code', $code)->firstOrFail();

        return response()->json(['data' => $this->serialize($registration)]);
    }

    private function registrationOrganization(User $actor, array $data, bool $portal): ?Organization
    {
        $id = $data['organization_id'] ?? null;
        if ($portal && $actor->requiresOrganizationForRegistration()) {
            if ($id === null) {
                throw ValidationException::withMessages(['organization_id' => 'Selecciona una organización autorizada.']);
            }
            $organization = $actor->authorizedOrganizations()->whereKey($id)->where('is_active', true)->lockForUpdate()->first();
            abort_unless($organization, 403, 'La organización no está autorizada.');
        } elseif ($id !== null) {
            abort_unless(! $portal && $actor->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
            $organization = Organization::query()->where('is_active', true)->lockForUpdate()->findOrFail($id);
        } else {
            return null;
        }

        abort_unless((int) $organization->sector_id === (int) $data['child']['sector_id'] && $organization->sector->is_active, 403, 'El territorio no está autorizado para esa organización.');

        return $organization;
    }

    private function portalDetails(CampaignRegistration $item, ?bool $unresolved = null): array
    {
        return [
            'code' => $item->code,
            'child_name' => trim($item->child->first_name.' '.$item->child->last_name.' '.$item->child->second_last_name),
            'campaign' => $item->campaign->name,
            'sector' => $item->deliveryPoint->sector->name,
            'point' => $item->deliveryPoint->name,
            'status' => $item->status->value,
            'pickup' => $item->pickupDetails(),
            'pickup_qr' => PickupQr::issue($item),
            'validation_status' => $item->validation_status,
            'possible_duplicate' => $unresolved ?? MunicipalRegistrationReview::unresolvedFor($item),
            'municipal_observation' => $item->validation_status !== 'observed' ? null
                : ($unresolved !== null ? $item->portal_observation : DB::table('municipal_registration_decisions')
                    ->where('campaign_registration_id', $item->id)->where('decision', 'observed')->latest('id')->value('reason')),
            'age' => $item->ageAtCampaignReference(), 'age_group' => $item->ageGroup(), 'sex' => $item->child->sex,
            'organization' => $item->organization?->name,
            'rejection_status' => $item->latestRejectionRequest?->status,
        ];
    }

    private function baseQuery(): Builder
    {
        return CampaignRegistration::query()->with([
            'child.sector:id,code,name',
            'child.currentGuardians:id,first_name,last_name,second_last_name',
            'campaign:id,name,year,starts_on,ends_on,status',
            'deliveryPoint:id,sector_id,code,name,address,is_active',
            'deliveryPoint.sector:id,code,name,is_active',
            'deliveryPoint.schedules',
            'organization:id,name',
        ]);
    }

    private function serialize(CampaignRegistration $registration): array
    {
        $child = $registration->child;
        $age = $registration->ageAtCampaignReference();

        return [
            'id' => $registration->id,
            'code' => $registration->code,
            'status' => $registration->status->value,
            'registered_at' => $registration->registered_at?->toISOString(),
            'validation_status' => $registration->validation_status,
            'organization' => $registration->organization?->name,
            'pickup' => $registration->pickupDetails(),
            'campaign' => ['id' => $registration->campaign->id, 'name' => $registration->campaign->name, 'year' => $registration->campaign->year, 'status' => $registration->campaign->status->value],
            'delivery_point' => ['id' => $registration->deliveryPoint->id, 'code' => $registration->deliveryPoint->code, 'name' => $registration->deliveryPoint->name, 'sector' => $registration->deliveryPoint->sector],
            'child' => [
                'id' => $child->id, 'first_name' => $child->first_name, 'last_name' => $child->last_name,
                'second_last_name' => $child->second_last_name, 'birth_date' => $child->birth_date->toDateString(),
                'age_at_campaign_reference' => $age, 'age_group' => $registration->ageGroup(), 'sex' => $child->sex, 'address' => $child->address,
                'observations' => $child->observations, 'sector' => $child->sector,
                'duplicate_review_status' => $child->duplicate_review_status,
                'guardians' => $child->currentGuardians->map(fn (Guardian $guardian): array => [
                    'id' => $guardian->id,
                    'name' => trim($guardian->first_name.' '.$guardian->last_name.' '.$guardian->second_last_name),
                ])->values(),
            ],
        ];
    }

    private function candidate(Child $child): array
    {
        return [
            'id' => $child->id, 'first_name' => $child->first_name, 'last_name' => $child->last_name,
            'second_last_name' => $child->second_last_name, 'birth_date' => $child->birth_date?->toDateString(),
            'duplicate_review_status' => $child->duplicate_review_status,
        ];
    }
}
