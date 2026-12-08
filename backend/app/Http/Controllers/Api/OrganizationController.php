<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Sector;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdministrator($request);
        $filters = $request->validate([
            'sector_id' => ['sometimes', 'integer', 'exists:sectors,id'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = Organization::query()->with('sector:id,name')->withCount('registrations')->orderBy('name')->orderBy('id');
        foreach (['sector_id', 'is_active'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        return response()->json($query->paginate($filters['per_page'] ?? 25));
    }

    public function store(Request $request, ActivityLogger $audit): JsonResponse
    {
        return $this->save($request, new Organization, $audit);
    }

    public function update(Request $request, Organization $organization, ActivityLogger $audit): JsonResponse
    {
        return $this->save($request, $organization, $audit);
    }

    public function memberships(Request $request, User $user): JsonResponse
    {
        $this->authorizeAdministrator($request);

        return response()->json(['data' => $user->authorizedOrganizations()->get(['organizations.id', 'organizations.name', 'organizations.sector_id'])]);
    }

    public function assign(Request $request, User $user, Organization $organization, ActivityLogger $audit): JsonResponse
    {
        return $this->setMembership($request, $user, $organization, $audit, true);
    }

    public function revoke(Request $request, User $user, Organization $organization, ActivityLogger $audit): JsonResponse
    {
        return $this->setMembership($request, $user, $organization, $audit, false);
    }

    private function save(Request $request, Organization $organization, ActivityLogger $audit): JsonResponse
    {
        $this->authorizeAdministrator($request);
        $data = $request->validate([
            'sector_id' => ['required', 'integer', 'exists:sectors,id'],
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(Organization::TYPES)],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['name'] = preg_replace('/\s+/u', ' ', trim($data['name']));
        $creating = ! $organization->exists;

        try {
            $result = DB::transaction(function () use ($request, $organization, $audit, $data, $creating): Organization {
                $current = $creating ? $organization : Organization::query()->lockForUpdate()->findOrFail($organization->id);
                $sector = Sector::query()->lockForUpdate()->findOrFail($data['sector_id']);
                if ($data['is_active'] && ! $sector->is_active) {
                    throw ValidationException::withMessages(['sector_id' => 'Selecciona un territorio activo.']);
                }
                if (! $creating && (int) $current->sector_id !== (int) $sector->id
                    && ($current->registrations()->exists() || $current->memberships()->exists())) {
                    throw ValidationException::withMessages(['sector_id' => 'La organización tiene historial y debe conservar su territorio.']);
                }
                $previousSector = $current->sector_id;
                $current->fill($data);
                $changedFields = array_keys($current->getDirty());
                $current->save();
                $audit->record($creating ? 'organization.created' : 'organization.updated', $request->user(), $current, [
                    'sector_id' => $current->sector_id,
                    'previous_sector_id' => $previousSector,
                    'is_active' => $current->is_active,
                    'fields' => $changedFields,
                ]);

                return $current->load('sector:id,name')->loadCount('registrations');
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Ya existe una organización de este tipo con el mismo nombre en el territorio.']);
        }

        return response()->json(['data' => $result], $creating ? 201 : 200);
    }

    private function setMembership(Request $request, User $user, Organization $organization, ActivityLogger $audit, bool $active): JsonResponse
    {
        $this->authorizeAdministrator($request);
        DB::transaction(function () use ($request, $user, $organization, $audit, $active): void {
            $currentUser = User::query()->whereNull('deleted_at')->lockForUpdate()->findOrFail($user->id);
            $currentOrg = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $membership = $currentOrg->memberships()->where('user_id', $currentUser->id)->whereNull('revoked_at')->first();

            if ($active) {
                abort_unless($currentUser->requiresOrganizationForRegistration(), 422, 'La cuenta debe tener un rol con alcance por organización (por ejemplo, Encargado).');
                abort_unless($currentOrg->is_active && $currentOrg->sector->is_active, 422, 'La organización y el territorio deben estar activos.');
                if ($membership !== null) {
                    return;
                }
                $membership = OrganizationMembership::query()->create([
                    'user_id' => $currentUser->id, 'organization_id' => $currentOrg->id,
                    'granted_by' => $request->user()->id, 'granted_at' => now(),
                ]);
            } else {
                if ($membership === null) {
                    return;
                }
                // CR-01: una cuenta territorial activa no puede quedar sin organización.
                $others = $currentUser->authorizedOrganizations()->where('organizations.id', '<>', $currentOrg->id)->exists();
                if ($currentUser->is_active && $currentUser->requiresOrganizationForRegistration() && ! $others) {
                    throw ValidationException::withMessages(['organization_id' => 'La cuenta debe conservar al menos una organización. Asocia la nueva antes de quitar esta.']);
                }
                $membership->update(['revoked_by' => $request->user()->id, 'revoked_at' => now()]);
            }

            $audit->record($active ? 'organization.membership_granted' : 'organization.membership_revoked', $request->user(), $membership, [
                'user_id' => $currentUser->id, 'organization_id' => $currentOrg->id,
            ]);
        }, attempts: 3);

        return response()->json([], 204);
    }

    private function authorizeAdministrator(Request $request): void
    {
        abort_unless($request->user()->can('organizations.manage'), 403);
    }
}
