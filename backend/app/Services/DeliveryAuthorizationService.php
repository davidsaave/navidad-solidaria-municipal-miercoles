<?php

namespace App\Services;

use App\Enums\AuthorizationMethod;
use App\Enums\RegistrationStatus;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryAuthorization;
use App\Models\Guardian;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeliveryAuthorizationService
{
    public function __construct(
        private readonly ActivityLogger $audit,
        private readonly RutProtectionService $rutProtection,
    ) {}

    /** Returns the code only once; the caller must deliver it through an approved private channel. */
    public function issueCode(User $actor, CampaignRegistration $registration, Guardian $guardian, string $authorizedPerson, string $authorizedPersonRut): array
    {
        $this->authorize($actor);
        $authorizedPerson = trim($authorizedPerson);
        if ($authorizedPerson === '' || mb_strlen($authorizedPerson) > 200) {
            throw ValidationException::withMessages(['authorized_person_name' => 'Indica el nombre de la persona autorizada.']);
        }
        $protectedRut = $this->rutProtection->protect($authorizedPersonRut);

        return DB::transaction(function () use ($actor, $registration, $guardian, $authorizedPerson, $protectedRut): array {
            $registration = CampaignRegistration::query()->lockForUpdate()->findOrFail($registration->id);
            $this->assertRegistrationCanReceiveAuthorization($registration);
            Child::query()->lockForUpdate()->findOrFail($registration->child_id);
            $guardian = Guardian::query()->lockForUpdate()->findOrFail($guardian->id);
            $this->assertGuardianCanAuthorize($registration, $guardian);

            $now = now()->utc();
            $instant = $now->toISOString();
            DeliveryAuthorization::query()
                ->where('method', AuthorizationMethod::OneTimeCode)
                ->whereNull('revoked_at')
                ->whereNull('consumed_at')
                ->whereNotNull('code_hmac')
                ->where('expires_at', '<=', $instant)
                ->update(['revoked_at' => $now, 'code_hmac' => null, 'updated_at' => $now]);
            DeliveryAuthorization::query()
                ->where('campaign_registration_id', $registration->id)
                ->where('method', AuthorizationMethod::OneTimeCode)
                ->whereNull('revoked_at')
                ->whereNull('consumed_at')
                ->where('expires_at', '>', $instant)
                ->update(['revoked_at' => $now, 'code_hmac' => null, 'updated_at' => $now]);

            do {
                $plainCode = (string) random_int(100000, 999999);
                $codeDigest = $this->digest($plainCode);
            } while (DeliveryAuthorization::query()->where('code_hmac', $codeDigest)->exists());
            $authorization = DeliveryAuthorization::query()->create([
                'campaign_registration_id' => $registration->id,
                'authorizing_guardian_id' => $guardian->id,
                'method' => AuthorizationMethod::OneTimeCode,
                'authorized_person_name' => $authorizedPerson,
                'authorized_person_rut_ciphertext' => $protectedRut['ciphertext'],
                'authorized_person_rut_hmac' => $protectedRut['hmac'],
                'code_hmac' => $codeDigest,
                'expires_at' => $now->addMinutes($this->ttlMinutes()),
                'issued_by' => $actor->id,
            ]);
            $this->audit->record('delivery.authorization_issued', $actor, $authorization, ['method' => 'codigo_unico']);

            return ['authorization' => $authorization, 'code' => $plainCode];
        }, attempts: 3);
    }

    public function documentInPerson(User $actor, CampaignRegistration $registration, Guardian $guardian, string $authorizedPerson, string $authorizedPersonRut, string $reference): DeliveryAuthorization
    {
        $this->authorize($actor);
        if (trim($authorizedPerson) === '' || trim($reference) === '') {
            throw ValidationException::withMessages(['authorization' => 'El nombre y la referencia presencial son obligatorios.']);
        }
        $protectedRut = $this->rutProtection->protect($authorizedPersonRut);

        return DB::transaction(function () use ($actor, $registration, $guardian, $authorizedPerson, $protectedRut, $reference): DeliveryAuthorization {
            $registration = CampaignRegistration::query()->lockForUpdate()->findOrFail($registration->id);
            $this->assertRegistrationCanReceiveAuthorization($registration);
            Child::query()->lockForUpdate()->findOrFail($registration->child_id);
            $guardian = Guardian::query()->lockForUpdate()->findOrFail($guardian->id);
            $this->assertGuardianCanAuthorize($registration, $guardian);

            $now = now()->utc();
            $instant = $now->toISOString();
            DeliveryAuthorization::query()
                ->where('method', AuthorizationMethod::OneTimeCode)
                ->whereNull('revoked_at')
                ->whereNull('consumed_at')
                ->whereNotNull('code_hmac')
                ->where('expires_at', '<=', $instant)
                ->update(['revoked_at' => $now, 'code_hmac' => null, 'updated_at' => $now]);
            DeliveryAuthorization::query()
                ->where('campaign_registration_id', $registration->id)
                ->where('method', AuthorizationMethod::OneTimeCode)
                ->whereNull('revoked_at')
                ->whereNull('consumed_at')
                ->where('expires_at', '>', $instant)
                ->update(['revoked_at' => $now, 'code_hmac' => null, 'updated_at' => $now]);

            $authorization = DeliveryAuthorization::query()->create([
                'campaign_registration_id' => $registration->id,
                'authorizing_guardian_id' => $guardian->id,
                'method' => AuthorizationMethod::InPerson,
                'authorized_person_name' => trim($authorizedPerson),
                'authorized_person_rut_ciphertext' => $protectedRut['ciphertext'],
                'authorized_person_rut_hmac' => $protectedRut['hmac'],
                'documented_by' => $actor->id,
                'documented_at' => now(),
                'documentation_reference' => trim($reference),
                'issued_by' => $actor->id,
            ]);
            $this->audit->record('delivery.authorization_documented', $actor, $authorization, ['method' => 'presencial']);

            return $authorization;
        }, attempts: 3);
    }

    public function matchesCode(DeliveryAuthorization $authorization, string $code): bool
    {
        return preg_match('/^\d{6}$/', $code) === 1
            && $authorization->code_hmac !== null
            && hash_equals($authorization->code_hmac, $this->digest($code));
    }

    public function revoke(User $actor, CampaignRegistration $registration, DeliveryAuthorization $authorization): void
    {
        $this->authorize($actor);
        DB::transaction(function () use ($actor, $registration, $authorization): void {
            $registration = CampaignRegistration::query()->lockForUpdate()->findOrFail($registration->id);
            $current = $registration->authorizations()->lockForUpdate()->findOrFail($authorization->id);
            if ($current->revoked_at || $current->consumed_at) {
                throw ValidationException::withMessages(['authorization' => 'La autorización ya fue revocada o utilizada.']);
            }
            $current->update(['revoked_at' => now(), 'code_hmac' => null]);
            $this->audit->record('delivery.authorization_revoked', $actor, $current, ['method' => $current->method->value]);
        }, attempts: 3);
    }

    public function matchesRecipientRut(DeliveryAuthorization $authorization, string $rut): bool
    {
        try {
            $hmac = $this->rutProtection->lookupHash($rut);
        } catch (ValidationException) {
            return false;
        }

        return hash_equals($authorization->authorized_person_rut_hmac, $hmac);
    }

    private function assertGuardianCanAuthorize(CampaignRegistration $registration, Guardian $guardian): void
    {
        $linked = $registration->child->guardians()->whereKey($guardian->id)->wherePivotNull('ended_at')->exists();
        if (! $guardian->is_active || ! $linked) {
            throw ValidationException::withMessages(['guardian' => 'Solo un apoderado activo y vinculado puede autorizar.']);
        }
    }

    private function assertRegistrationCanReceiveAuthorization(CampaignRegistration $registration): void
    {
        if (! in_array($registration->status, [
            RegistrationStatus::Registered,
            RegistrationStatus::ToyAssigned,
        ], true)) {
            throw ValidationException::withMessages(['registration' => 'La inscripción no admite nuevas autorizaciones.']);
        }
    }

    private function digest(string $code): string
    {
        $key = config('services.delivery_authorization_hmac_key');
        if (! is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('DELIVERY_AUTHORIZATION_HMAC_KEY debe configurarse con al menos 32 bytes.');
        }

        return hash_hmac('sha256', 'delivery-code:'.$code, $key);
    }

    private function ttlMinutes(): int
    {
        return max(1, min((int) config('services.delivery_authorization_code_ttl_minutes', 10), 60));
    }

    private function authorize(User $actor): void
    {
        if (! $actor->can('deliveries.register')) {
            throw ValidationException::withMessages(['authorization' => 'No tienes autorización para gestionar autorizaciones de entrega.']);
        }
    }
}
