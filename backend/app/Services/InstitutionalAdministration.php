<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\RoleNames;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;

class InstitutionalAdministration
{
    public function __construct(
        private readonly InstitutionalAuthorization $authorization,
        private readonly InstitutionalConsumptionJournal $journal,
    ) {}

    public function execute(string $document, string $operation, #[\SensitiveParameter] string $password, ?array $identity): void
    {
        $passwordHash = Hash::make($password);

        DB::transaction(function () use ($document, $operation, $password, $passwordHash, $identity): void {
            $role = Role::query()->where('name', RoleNames::ADMINISTRATOR)->where('guard_name', 'web')
                ->lockForUpdate()->first();
            $installation = DB::table('administration_installation')->where('singleton', true)->lockForUpdate()->first();
            $decision = $this->authorization->verify($document, $operation);
            $this->require($role && $installation
                && $installation->installation_id === $decision['installation_id']
                && $installation->environment === $decision['environment'], 'Destino sin aprovisionamiento institucional válido.');
            $this->require(! DB::table('institutional_admin_authorizations')->where('id', $decision['authorization_id'])->exists(),
                'La autorización ya fue consumida.');

            if ($operation === 'bootstrap') {
                $this->require($installation->state === 'initial' && ! User::query()->exists() && ! ActivityLog::query()->exists(),
                    'El arranque requiere una instalación nueva acreditada.');
                $this->require($identity !== null && hash_equals($decision['identity_sha256'], InstitutionalAuthorization::identity(
                    null, $identity['name'], $identity['email'], [RoleNames::ADMINISTRATOR]
                )), 'La identidad no coincide con el expediente.');
                $user = null;
            } else {
                $this->require($installation->state === 'established', 'La recuperación requiere una instalación establecida.');
                $user = User::query()->with(['roles', 'permissions', 'activationApproval'])
                    ->lockForUpdate()->find($decision['account_id']);
                $this->require($user && $user->deleted_at === null && $user->hasRole($role) && hash_equals($decision['identity_sha256'], InstitutionalAuthorization::identity(
                    $user->id, $user->name, $user->email, $user->roles->pluck('name')->all(),
                    $user->permissions->map(fn ($permission) => $permission->guard_name.':'.$permission->name)->all()
                )), 'La identidad o sus facultades no coinciden con el expediente.');
                $this->require(! Hash::check($password, $user->password), 'Se requiere una contraseña nueva.');
                $this->require(! User::query()->role($role)->where('is_active', true)->with(['roles', 'activationApproval'])
                    ->get()->contains(fn (User $administrator) => $administrator->canSignIn()), 'Todavía hay un Administrador elegible.');
            }

            $decision = $this->authorization->verify($document, $operation);
            $committed = DB::table('institutional_admin_authorizations')->get(['id', 'operation', 'payload_sha256']);
            $this->journal->reserve($decision, $committed);
            $this->require($this->authorization->verify($document, $operation) === $decision,
                'La política institucional cambió durante la operación.');

            if ($user === null) {
                $user = User::query()->create($identity + ['password' => $passwordHash, 'is_active' => false]);
                $user->assignRole($role);
                $user->load(['roles', 'activationApproval']);
            } else {
                $this->invalidateAccess($user);
            }

            $at = now('UTC');
            DB::table('institutional_admin_authorizations')->insert([
                'id' => $decision['authorization_id'],
                'user_id' => $user->id,
                'operation' => $operation,
                'key_id' => $decision['key_id'],
                'identity_reference' => $decision['identity_reference'],
                'reason' => $decision['reason'],
                'payload_sha256' => $decision['payload_sha256'],
                'issued_at' => $decision['issued_at'],
                'authorization_expires_at' => $decision['authorization_expires_at'],
                'consumed_at' => $at->toIso8601String(),
            ]);
            $previous = $user->activationApproval;
            if ($previous && $previous->revoked_at === null) {
                $previous->update(['revoked_at' => $at]);
            }

            $approval = $user->activationApproval()->make([
                'identity_fingerprint' => $user->activationIdentityFingerprint(),
                'reference' => $decision['authorization_id'],
                'expires_at' => CarbonImmutable::parse($decision['approval_expires_at']),
            ]);
            $approval->institutional_authorization_id = $decision['authorization_id'];
            $approval->save();
            $user->forceFill([
                'activation_review_required' => true,
                'is_active' => true,
                'password' => $passwordHash,
                'remember_token' => Str::random(60),
                'session_generation' => (int) $user->session_generation + 1,
            ])->save();

            if ($operation === 'bootstrap') {
                DB::table('administration_installation')->where('singleton', true)->update(['state' => 'established']);
            }

            ActivityLog::query()->create([
                'event' => $operation === 'bootstrap' ? 'admin.bootstrap_created' : 'admin.recovery_completed',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'metadata' => [
                    'authorization_id' => $decision['authorization_id'],
                    'approval_id' => $approval->id,
                    'previous_approval_id' => $previous?->id,
                    'key_id' => $decision['key_id'],
                    'reason' => $decision['reason'],
                ],
            ]);
        });
    }

    private function invalidateAccess(User $user): void
    {
        $broker = config('auth.passwords.'.config('auth.defaults.passwords'));
        $this->require(config('session.driver') === 'database'
            && DB::connection(config('session.connection')) === DB::connection()
            && ($broker['driver'] ?? 'database') === 'database'
            && DB::connection($broker['connection'] ?? null) === DB::connection(),
            'La recuperación requiere sesiones y tokens de restablecimiento en la conexión transaccional.');

        DB::table(config('session.table'))->where('user_id', $user->id)->delete();
        DB::table($broker['table'])->where('email', $user->email)->delete();
    }

    private function require(bool $valid, string $message): void
    {
        if (! $valid) {
            throw new InvalidArgumentException($message);
        }
    }
}
