<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'is_active', 'delivery_point_id'])]
#[Hidden(['password', 'remember_token', 'session_generation'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public function activationApproval(): HasOne
    {
        return $this->hasOne(UserActivationApproval::class)->latestOfMany();
    }

    public function activationIdentityFingerprint(): string
    {
        $this->loadMissing('roles');
        $roles = $this->roles->pluck('name')->sort()->values()->all();

        return hash_hmac('sha256', json_encode([
            $this->getKey(), $this->name, $this->email, $roles,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public function hasMatchingActivationApproval(): bool
    {
        $approval = $this->activationApproval;

        return $approval !== null
            && $approval->revoked_at === null
            && hash_equals($approval->identity_fingerprint, $this->activationIdentityFingerprint());
    }

    public function hasValidActivationApproval(?CarbonInterface $at = null): bool
    {
        return $this->hasMatchingActivationApproval()
            && $this->activationApproval->expires_at->gt($at ?? now('UTC'));
    }

    public function canSignIn(?CarbonInterface $at = null): bool
    {
        return $this->deleted_at === null && $this->is_active && (! $this->activation_review_required || $this->hasValidActivationApproval($at));
    }

    public function operationalPermissions(): ?array
    {
        if ($this->hasRole(RoleNames::ADMINISTRATOR, 'web')) {
            return null;
        }
        if ($this->isPointDeliverer()) {
            return $this->delivery_point_id === null ? [] : [
                'deliveries.register',
                'deliveries.receipts.view_own',
                'deliveries.evidence.download_own',
                'deliveries.evidence.upload_own',
            ];
        }

        return $this->hasRole(RoleNames::MANAGER, 'web') ? PermissionCatalog::PORTAL : null;
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->whereNull('users.deleted_at');
    }

    public function authorizedOrganizations(): Builder
    {
        return Organization::query()->whereHas('memberships', fn (Builder $query) => $query
            ->where('user_id', $this->id)->whereNull('revoked_at'));
    }

    public function requiresOrganizationForRegistration(): bool
    {
        return $this->hasRole(RoleNames::MANAGER, 'web') && ! $this->hasRole(RoleNames::ADMINISTRATOR, 'web');
    }

    public function isPointDeliverer(): bool
    {
        return ! $this->hasRole(RoleNames::ADMINISTRATOR, 'web') && $this->hasRole(RoleNames::DELIVERER, 'web');
    }

    public function canDeliverAt(int $pointId): bool
    {
        return ! $this->isPointDeliverer() || (int) $this->delivery_point_id === $pointId;
    }

    public function canUseGeneralRegistrations(string $permission): bool
    {
        if (! $this->getPermissionsViaRoles()->contains('name', $permission)) {
            return false;
        }

        return $this->hasRole(RoleNames::ADMINISTRATOR, 'web')
            || $this->getAllPermissions()->pluck('name')->diff(PermissionCatalog::PORTAL)->isNotEmpty();
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => mb_strtolower(trim($value)),
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'activation_review_required' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }
}
