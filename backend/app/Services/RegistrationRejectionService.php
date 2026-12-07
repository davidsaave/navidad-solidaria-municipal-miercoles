<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\RegistrationStatus;
use App\Models\CampaignRegistration;
use App\Models\RegistrationRejectionRequest;
use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class RegistrationRejectionService
{
    public function __construct(private readonly ActivityLogger $audit) {}

    public function findOwned(User $actor, string $code, bool $lock = false): CampaignRegistration
    {
        $query = CampaignRegistration::query()->visibleInPortal($actor)->where('code', mb_strtoupper(trim($code)));

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function isEligible(CampaignRegistration $registration): bool
    {
        return $registration->status === RegistrationStatus::Registered
            && ! $registration->assignments()->where('status', '<>', AssignmentStatus::Cancelled->value)->exists();
    }

    public function findEligible(User $actor, string $code): CampaignRegistration
    {
        $registration = $this->findOwned($actor, $code);
        $this->assertEligible($registration);
        $this->assertNoPending($registration);

        return $registration;
    }

    public function submit(User $original, string $code, string $reason): RegistrationRejectionRequest
    {
        $reason = $this->requiredText($reason, 'reason');

        return DB::transaction(function () use ($original, $code, $reason): RegistrationRejectionRequest {
            $actor = $this->lockActor($original, PermissionCatalog::REQUEST_REJECTION);
            $registration = $this->findOwned($actor, $code, lock: true);
            $this->assertEligible($registration);
            $this->assertNoPending($registration);

            $request = RegistrationRejectionRequest::query()->create([
                'campaign_registration_id' => $registration->id,
                'requester_id' => $actor->id,
                'reason' => $reason,
                'status' => RegistrationRejectionRequest::PENDING,
                'requested_at' => now(),
            ]);
            $this->audit->record('registration_rejection.requested', $actor, $request, ['registration_id' => $registration->id]);

            return $request->setRelation('registration', $registration);
        }, attempts: 3);
    }

    public function resolve(User $original, RegistrationRejectionRequest $request, string $decision, string $justification): RegistrationRejectionRequest
    {
        $justification = $this->requiredText($justification, 'justification');
        if (! in_array($decision, [RegistrationRejectionRequest::APPROVED, RegistrationRejectionRequest::DENIED], true)) {
            throw ValidationException::withMessages(['decision' => 'Selecciona una decisión válida.']);
        }

        return DB::transaction(function () use ($original, $request, $decision, $justification): RegistrationRejectionRequest {
            $reviewer = $this->lockActor($original, PermissionCatalog::REVIEW_REJECTION);
            abort_unless($reviewer->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);

            $registration = CampaignRegistration::query()->lockForUpdate()->findOrFail($request->campaign_registration_id);
            $current = RegistrationRejectionRequest::query()->lockForUpdate()->findOrFail($request->id);
            abort_if((int) $current->requester_id === (int) $reviewer->id, 403, 'No puedes resolver una solicitud propia.');
            abort_unless($current->status === RegistrationRejectionRequest::PENDING, 409, 'Esta solicitud ya fue resuelta.');

            $eligible = $this->isEligible($registration);
            if ($decision === RegistrationRejectionRequest::APPROVED && ! $eligible) {
                abort(409, 'La postulación ya no cumple los requisitos. Si tiene un juguete asignado, fue entregada o fue anulada, solo puedes denegar la solicitud.');
            }

            $current->forceFill([
                'status' => $decision,
                'reviewer_id' => $reviewer->id,
                'resolved_at' => now(),
                'justification' => $justification,
            ])->save();

            $event = $decision === RegistrationRejectionRequest::APPROVED ? 'registration_rejection.approved' : 'registration_rejection.denied';
            $this->audit->record($event, $reviewer, $current, ['registration_id' => $registration->id]);

            return $current->setRelation('registration', $registration);
        }, attempts: 3);
    }

    private function lockActor(User $original, string $permission): User
    {
        Role::query()->where(['guard_name' => 'web', 'name' => RoleNames::ADMINISTRATOR])->sharedLock()->firstOrFail();
        $actor = User::query()->with(['roles.permissions', 'permissions', 'activationApproval'])
            ->lock('FOR NO KEY UPDATE')->findOrFail($original->id);
        // Misma regla que Gate::before: el Encargado recibe los permisos del portal por su rol.
        $granted = $actor->operationalPermissions() ?? $actor->getAllPermissions()->where('guard_name', 'web')->pluck('name')->all();
        abort_unless($actor->canSignIn() && (int) $actor->session_generation === (int) $original->session_generation
            && in_array($permission, $granted, true), 403);

        return $actor;
    }

    private function requiredText(string $text, string $field): string
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 1000) {
            throw ValidationException::withMessages([$field => 'Ingresa un texto de entre 1 y 1.000 caracteres.']);
        }

        return $text;
    }

    private function assertEligible(CampaignRegistration $registration): void
    {
        abort_unless($this->isEligible($registration), 409, 'La postulación no cumple los requisitos para solicitar rechazo.');
    }

    private function assertNoPending(CampaignRegistration $registration): void
    {
        abort_if(RegistrationRejectionRequest::query()->where('campaign_registration_id', $registration->id)
            ->where('status', RegistrationRejectionRequest::PENDING)->exists(), 409, 'Esta postulación ya tiene una solicitud pendiente de revisión.');
    }
}
