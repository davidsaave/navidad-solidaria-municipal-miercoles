<?php

namespace App\Services;

use App\Models\Child;
use App\Models\Sector;
use App\Models\User;
use App\Support\ChildDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ChildRegistrationService
{
    public function __construct(
        private readonly RutProtectionService $rutProtection,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * @param  bool  $allowDuplicateDocument  CR-05: permite un segundo registro con el mismo documento
     *                                        cuando la inscripción lleva una justificación para revisión municipal.
     */
    public function create(User $actor, array $input, bool $portal = false, bool $municipalReview = false, bool $allowDuplicateDocument = false): Child
    {
        $this->assertPermission($actor, $portal ? 'campaign_registrations.create' : 'children.create');

        $data = Validator::make($input, [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'second_last_name' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'sex' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'observations' => ['nullable', 'string', 'max:2000'],
            ...ChildDocument::rules(),
        ])->validate();

        return DB::transaction(function () use ($actor, $data, $portal, $municipalReview, $allowDuplicateDocument): Child {
            $document = ChildDocument::fromInput($data);
            $protectedRut = $document ? $this->rutProtection->protectDocument($document['type'], $document['number']) : null;

            if (! empty($data['sector_id']) && ! Sector::query()->whereKey($data['sector_id'])->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['sector_id' => 'El sector seleccionado no está activo.']);
            }

            if ($protectedRut && ! $allowDuplicateDocument && Child::query()->where('rut_hmac', $protectedRut['hmac'])->exists()) {
                throw ValidationException::withMessages(['document_number' => 'Ya existe un niño con ese '.ChildDocument::LABELS[$protectedRut['type']].'.']);
            }

            $possibleDuplicates = $protectedRut === null && ! $municipalReview
                ? Child::potentialDuplicates($data['birth_date'])
                    ->where('status', 'active')->lockForUpdate()->get()
                    ->filter(fn (Child $candidate): bool => $candidate->mayMatchName(
                        $data['first_name'],
                        $data['last_name'],
                        $data['second_last_name'] ?? null,
                    ))
                : collect();

            if ($portal && $possibleDuplicates->contains(fn (Child $candidate): bool => (int) $candidate->created_by !== (int) $actor->id)) {
                throw ValidationException::withMessages(['child' => 'La postulación requiere revisión por un funcionario autorizado.']);
            }

            foreach ($possibleDuplicates as $possibleDuplicate) {
                $possibleDuplicate->forceFill(['duplicate_review_status' => 'pendiente'])->save();
            }

            $child = new Child([
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'second_last_name' => isset($data['second_last_name']) ? trim($data['second_last_name']) : null,
                'birth_date' => $data['birth_date'],
                'sex' => $data['sex'] ?? null,
                'address' => isset($data['address']) ? trim($data['address']) : null,
                'sector_id' => $data['sector_id'] ?? null,
                'observations' => isset($data['observations']) ? trim($data['observations']) : null,
                'rut_ciphertext' => $protectedRut['ciphertext'] ?? null,
                'rut_hmac' => $protectedRut['hmac'] ?? null,
                'document_type' => $protectedRut['type'] ?? null,
                'duplicate_review_status' => $possibleDuplicates->isNotEmpty() ? 'pendiente' : 'no_aplica',
                'created_by' => $actor->getKey(),
            ]);
            $child->save();

            $this->activityLogger->record('child.created', $actor, $child, [
                'rut_provided' => $protectedRut !== null,
                'duplicate_review_required' => $possibleDuplicates->isNotEmpty(),
            ]);

            if ($possibleDuplicates->isNotEmpty()) {
                $this->activityLogger->record('child.duplicate_review_required', $actor, $child, [
                    'candidate_count' => $possibleDuplicates->count(),
                ]);
            }

            return $child;
        }, attempts: 3);
    }

    public function potentialDuplicates(User $actor, array $input, bool $portal = false): Collection
    {
        $this->assertPermission($actor, $portal ? 'campaign_registrations.create' : 'children.create');
        $data = Validator::make($input, [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'second_last_name' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            ...ChildDocument::rules(),
        ])->validate();

        if ($document = ChildDocument::fromInput($data)) {
            $hmac = $this->rutProtection->documentLookupHash($document['type'], $document['number']);

            // Primero los registros principales: un duplicado ya vinculado no se ofrece como original.
            return Child::query()->where('rut_hmac', $hmac)->orderByRaw('municipal_canonical_id is not null')->orderBy('id')->limit(10)->get();
        }

        return Child::potentialDuplicates($data['birth_date'])
            ->where('status', 'active')
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->filter(fn (Child $candidate): bool => $candidate->mayMatchName(
                $data['first_name'], $data['last_name'], $data['second_last_name'] ?? null,
            ))
            ->take(10)
            ->values();
    }

    public function recordRut(User $actor, Child $child, string $rut): Child
    {
        $this->assertPermission($actor, 'children.create');
        $protected = $this->rutProtection->protectDocument('rut', $rut);

        if (Child::query()->where('rut_hmac', $protected['hmac'])->whereKeyNot($child->getKey())->exists()) {
            throw ValidationException::withMessages(['rut' => 'Ya existe otro niño con ese RUT.']);
        }

        $child->forceFill(['rut_ciphertext' => $protected['ciphertext'], 'rut_hmac' => $protected['hmac'], 'document_type' => 'rut'])->save();
        $this->activityLogger->record('child.rut_recorded', $actor, $child);

        return $child->refresh();
    }

    public function resolvePossibleDuplicate(User $actor, Child $child, string $decision, ?Child $canonicalChild = null, bool $portal = false): Child
    {
        $this->assertPermission($actor, $portal ? 'campaign_registrations.create' : 'children.create');

        if (! in_array($decision, ['no_duplicado', 'duplicado_confirmado'], true)) {
            throw ValidationException::withMessages(['decision' => 'La decisión de revisión no es válida.']);
        }

        if ($decision === 'duplicado_confirmado' && (! $canonicalChild || $canonicalChild->is($child))) {
            throw ValidationException::withMessages(['canonical_child' => 'Indica el registro original que se conservará.']);
        }

        $child->forceFill([
            'duplicate_review_status' => $decision,
            'possible_duplicate_of' => $decision === 'duplicado_confirmado' ? $canonicalChild?->getKey() : null,
            'duplicate_reviewed_by' => $actor->getKey(),
            'duplicate_reviewed_at' => now(),
        ])->save();
        $this->activityLogger->record('child.duplicate_reviewed', $actor, $child, ['decision' => $decision]);

        return $child->refresh();
    }

    private function assertPermission(User $actor, string $permission): void
    {
        if (! $actor->can($permission)) {
            throw ValidationException::withMessages(['authorization' => 'No tienes autorización para esta operación.']);
        }
    }
}
