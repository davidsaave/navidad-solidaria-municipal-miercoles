<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\AdminUserManager;
use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = User::query()->whereNull('deleted_at')->with(['roles', 'permissions', 'activationApproval'])->orderBy('name')->orderBy('id');

        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = mb_strtolower(addcslashes($filters['search'], '%_\\'));
            $query->where(function ($builder) use ($search): void {
                $builder->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(email) LIKE ?', ["%{$search}%"]);
            });
        }

        if (array_key_exists('is_active', $filters)) {
            $query->where('is_active', $filters['is_active']);
        }

        return UserResource::collection($query->paginate($filters['per_page'] ?? 15));
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user->load('roles'));
    }

    public function store(Request $request, AdminUserManager $userManager): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }

        // El punto de entrega y la organización dependen de los permisos de alcance del rol elegido, no de su nombre.
        $roleHas = fn (string $scope): bool => is_string($request->input('roles.0')) && Role::query()->where('guard_name', 'web')
            ->where('name', $request->input('roles.0'))->whereHas('permissions', fn ($query) => $query->where('name', $scope))->exists();
        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => [
                'bail', 'required', 'string', 'confirmed', Password::min(12)->letters()->numbers(),
                function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('La contraseña admite hasta 72 bytes y no puede incluir caracteres nulos.');
                    }
                },
            ],
            'password_confirmation' => ['required', 'string'],
            'roles' => ['required', 'array', 'size:1'],
            'roles.*' => ['required', 'string', $this->assignableRole()],
            'delivery_point_id' => [
                Rule::requiredIf(fn () => $roleHas(PermissionCatalog::SCOPE_DELIVERY_POINT)),
                Rule::prohibitedIf(fn () => ! $roleHas(PermissionCatalog::SCOPE_DELIVERY_POINT)),
                'integer', Rule::exists('delivery_points', 'id')->where('is_active', true),
            ],
            'organization_id' => [
                // CR-01: las cuentas territoriales quedan asociadas a su organización (JJVV u otra).
                Rule::requiredIf(fn () => $roleHas(PermissionCatalog::SCOPE_ORGANIZATION) && ! $roleHas(PermissionCatalog::SCOPE_DELIVERY_POINT)),
                Rule::prohibitedIf(fn () => ! $roleHas(PermissionCatalog::SCOPE_ORGANIZATION)),
                'integer', Rule::exists('organizations', 'id')->where('is_active', true),
            ],
            'permissions' => ['prohibited'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'email.unique' => 'El correo electrónico ya está registrado.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password_confirmation.required' => 'La confirmación de contraseña es obligatoria.',
            'roles.required' => 'Selecciona un rol.',
            'delivery_point_id.required' => 'Selecciona un punto de entrega.',
            'organization_id.required' => 'Selecciona la organización (JJVV u otra) a la que pertenece la cuenta.',
            'organization_id.exists' => 'Selecciona una organización activa.',
        ]);

        try {
            $user = $userManager->create(
                $request->user(),
                array_intersect_key($attributes, array_flip(['name', 'email', 'password', 'delivery_point_id'])),
                $attributes['roles'],
                organizationId: isset($attributes['organization_id']) ? (int) $attributes['organization_id'] : null,
                mustChangePassword: true,
            );
        } catch (UniqueConstraintViolationException $exception) {
            if (! User::query()->where('email', $attributes['email'])->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => 'El correo electrónico ya está registrado.']);
        }

        return (new UserResource($user))->response()->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function update(Request $request, User $user, AdminUserManager $userManager): UserResource
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }

        $attributes = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        if ($attributes === []) {
            throw ValidationException::withMessages(['user' => 'Indica al menos un campo para actualizar.']);
        }

        return new UserResource($userManager->update($request->user(), $user, $attributes));
    }

    /** CR-02: asigna una contraseña temporal y obliga a cambiarla en el siguiente inicio de sesión. */
    public function resetPassword(Request $request, User $user, AdminUserManager $manager): JsonResponse
    {
        $data = $request->validate([
            'password' => [
                'bail', 'required', 'string', 'confirmed', Password::min(12)->letters()->numbers(),
                function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('La contraseña admite hasta 72 bytes y no puede incluir caracteres nulos.');
                    }
                },
            ],
        ], [
            'password.required' => 'La contraseña temporal es obligatoria.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);
        $manager->resetPassword($request->user(), $user, $data['password']);

        return response()->json(null, JsonResponse::HTTP_NO_CONTENT);
    }

    public function destroy(Request $request, User $user, AdminUserManager $manager): JsonResponse
    {
        abort_unless($request->user()->can('users.deactivate'), 403);
        $manager->retire($request->user(), $user);

        return response()->json(null, JsonResponse::HTTP_NO_CONTENT);
    }

    public function updateStatus(Request $request, User $user, AdminUserManager $userManager): UserResource
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        return new UserResource($userManager->updateStatus($request->user(), $user, $data['is_active']));
    }

    public function approveActivation(Request $request, User $user, AdminUserManager $userManager): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'roles' => ['present', 'array'],
            'roles.*' => ['required', 'distinct', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'reference' => ['sometimes', 'nullable', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/'],
            'expires_at' => ['required', 'date', 'after:now'],
        ]);
        $data['email'] = mb_strtolower(trim($data['email']));
        $approval = $userManager->approveActivation($request->user(), $user, $data, Carbon::parse($data['expires_at']));

        return response()->json(['approval_id' => $approval->id], JsonResponse::HTTP_CREATED);
    }

    public function revokeActivation(Request $request, User $user, AdminUserManager $userManager): JsonResponse
    {
        $userManager->revokeActivation($request->user(), $user);

        return response()->json(null, JsonResponse::HTTP_NO_CONTENT);
    }

    public function syncRegistrationPermissions(Request $request, User $user, AdminUserManager $manager): UserResource
    {
        $data = $request->validate([
            'permissions' => ['present', 'array', 'max:3'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(PermissionCatalog::PORTAL)],
        ]);

        return new UserResource($manager->syncRegistrationPermissions($request->user(), $user, $data['permissions']));
    }

    public function assignDeliveryPoint(Request $request, User $user, ActivityLogger $audit): UserResource
    {
        abort_unless($request->user()->can('users.update'), 403);
        $data = $request->validate([
            'delivery_point_id' => ['required', 'integer', Rule::exists('delivery_points', 'id')->where('is_active', true)],
        ]);
        $user = DB::transaction(function () use ($request, $user, $data, $audit): User {
            $target = User::query()->whereNull('deleted_at')->lockForUpdate()->findOrFail($user->id);
            abort_unless($target->isPointDeliverer(), 422, 'La cuenta debe tener el rol Entregador.');
            $previous = $target->delivery_point_id;
            $target->update($data);
            $audit->record('user.delivery_point_changed', $request->user(), $target, [
                'previous_delivery_point_id' => $previous,
                'delivery_point_id' => $target->delivery_point_id,
            ]);

            return $target;
        });

        return new UserResource($user->load('roles'));
    }

    public function syncRoles(Request $request, User $user, AdminUserManager $userManager): UserResource
    {
        $data = $request->validate([
            'roles' => ['present', 'array'],
            'roles.*' => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            // CR-01: al pasar a un rol territorial, la cuenta debe quedar asociada a su organización.
            'organization_id' => ['sometimes', 'nullable', 'integer', Rule::exists('organizations', 'id')->where('is_active', true)],
        ], [
            'organization_id.exists' => 'Selecciona una organización activa.',
        ]);

        return new UserResource($userManager->syncRoles($request->user(), $user, $data['roles'],
            isset($data['organization_id']) ? (int) $data['organization_id'] : null));
    }

    /** Cualquier rol existente es asignable, salvo el histórico Coordinador. */
    private function assignableRole(): Exists
    {
        return Rule::exists('roles', 'name')->where('guard_name', 'web')->whereNot('name', RoleNames::COORDINATOR);
    }
}
