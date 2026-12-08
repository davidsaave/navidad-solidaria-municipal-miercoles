<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GuardianRegistrationService
{
    public function __construct(
        private readonly RutProtectionService $rutProtection,
        private readonly SensitiveDataEncryptionService $encryption,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function create(User $actor, array $input, bool $portal = false): Guardian
    {
        $this->assertPermission($actor, $portal ? 'campaign_registrations.create' : 'children.create');

        $data = Validator::make($input, [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'second_last_name' => ['nullable', 'string', 'max:100'],
            'rut' => ['required', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
        ])->validate();

        $protectedRut = $this->rutProtection->protect($data['rut']);

        if (Guardian::query()->where('rut_hmac', $protectedRut['hmac'])->exists()) {
            throw ValidationException::withMessages(['rut' => 'Ya existe un apoderado con ese RUT.']);
        }

        return DB::transaction(function () use ($actor, $data, $protectedRut): Guardian {
            $guardian = Guardian::query()->create([
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'second_last_name' => isset($data['second_last_name']) ? trim($data['second_last_name']) : null,
                'rut_ciphertext' => $protectedRut['ciphertext'],
                'rut_hmac' => $protectedRut['hmac'],
                'phone_ciphertext' => $this->encryption->encrypt($data['phone'] ?? null),
                'email_ciphertext' => $this->encryption->encrypt($data['email'] ?? null),
                'is_active' => true,
            ]);

            $this->activityLogger->record('guardian.created', $actor, $guardian, ['rut_protected' => true]);

            return $guardian;
        }, attempts: 3);
    }

    public function findOrCreateForRegistration(User $actor, array $data, bool $portal): Guardian
    {
        $this->assertPermission($actor, $portal ? 'campaign_registrations.create' : 'children.create');
        if (! empty($data['without_run'])) {
            return $this->createWithoutRun($actor, $data);
        }
        $guardian = $this->findByRut($data['rut']);
        if ($guardian === null) {
            return $this->create($actor, $data, $portal);
        }

        $normalize = static fn (?string $name): string => mb_strtolower(Str::squish(Str::ascii($name ?? '')));
        if (! $guardian->is_active
            || $normalize($guardian->first_name) !== $normalize($data['first_name'])
            || $normalize($guardian->last_name) !== $normalize($data['last_name'])
            || (isset($data['second_last_name']) && $normalize($guardian->second_last_name) !== $normalize($data['second_last_name']))) {
            throw ValidationException::withMessages(['guardian.rut' => 'Comprueba el RUT y los nombres del adulto responsable. Si el problema continúa, solicita revisión municipal.']);
        }

        return $guardian;
    }

    /** CR-07: sin RUN no hay forma segura de reconocer a la misma persona, así que cada registro es nuevo. */
    private function createWithoutRun(User $actor, array $data): Guardian
    {
        return DB::transaction(function () use ($actor, $data): Guardian {
            $guardian = Guardian::query()->create([
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'second_last_name' => isset($data['second_last_name']) ? trim($data['second_last_name']) : null,
                'rut_ciphertext' => null,
                'rut_hmac' => null,
                'without_run' => true,
                'phone_ciphertext' => $this->encryption->encrypt($data['phone'] ?? null),
                'email_ciphertext' => $this->encryption->encrypt($data['email'] ?? null),
                'is_active' => true,
            ]);
            $this->activityLogger->record('guardian.created', $actor, $guardian, ['rut_protected' => false]);

            return $guardian;
        }, attempts: 3);
    }

    public function findByRut(string $rut): ?Guardian
    {
        return Guardian::query()->where('rut_hmac', $this->rutProtection->lookupHash($rut))->first();
    }

    private function assertPermission(User $actor, string $permission): void
    {
        if (! $actor->can($permission)) {
            throw ValidationException::withMessages(['authorization' => 'No tienes autorización para esta operación.']);
        }
    }
}
