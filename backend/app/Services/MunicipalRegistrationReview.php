<?php

namespace App\Services;

use App\Enums\RegistrationStatus;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\User;
use App\Support\ChildDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MunicipalRegistrationReview
{
    public function __construct(private readonly ActivityLogger $audit) {}

    public static function lock(): void
    {
        DB::select('select pg_advisory_xact_lock(20261201, 33)');
    }

    public function nameMatches(array $data): Collection
    {
        return Child::potentialDuplicates($data['birth_date'])->where('status', 'active')
            ->orderBy('id')->cursor()
            ->filter(fn (Child $candidate) => $candidate->mayMatchName($data['first_name'], $data['last_name'], $data['second_last_name'] ?? null))
            ->filter(fn (Child $candidate) => ChildDocument::fromInput($data) === null || $candidate->rut_hmac === null)
            ->collect();
    }

    public function attach(CampaignRegistration $registration, Collection $candidates): void
    {
        $rows = $candidates->reject(fn (Child $candidate) => $candidate->id === $registration->child_id)
            ->map(fn (Child $candidate) => ['campaign_registration_id' => $registration->id, 'candidate_child_id' => $candidate->id])
            ->values()->all();
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('municipal_registration_matches')->insertOrIgnore($chunk);
        }
    }

    public static function unresolvedFor(CampaignRegistration $registration): bool
    {
        return CampaignRegistration::query()->whereKey($registration->id)->withUnresolvedMunicipalMatches()->exists();
    }

    public static function blockReason(CampaignRegistration $registration, bool $allowPending = false): ?string
    {
        if ($registration->status === RegistrationStatus::Cancelled) {
            return 'La inscripción está anulada.';
        }
        if ($registration->validation_status !== null && $registration->validation_status !== 'validated'
            && ! ($allowPending && $registration->validation_status === 'pending')) {
            return 'La inscripción requiere validación municipal antes de asignar o entregar un juguete.';
        }
        if (self::unresolvedFor($registration)) {
            return 'La inscripción tiene una posible coincidencia pendiente de revisión municipal.';
        }

        $child = $registration->child;
        if ($child->municipal_canonical_id !== null || $child->duplicate_review_status === 'duplicado_confirmado') {
            return 'La inscripción corresponde a un duplicado confirmado.';
        }

        // Se busca por registro y también por documento, porque una duplicidad justificada crea otro registro del mismo niño.
        $awarded = DB::table('campaign_effective_awards')->where('campaign_id', $registration->campaign_id)
            ->where(fn ($query) => $query->where('child_id', $child->id)->when($child->rut_hmac !== null, fn ($query) => $query
                ->orWhereIn('child_id', Child::query()->select('id')->where('rut_hmac', $child->rut_hmac))))
            ->exists();

        return $awarded ? 'El beneficiario ya recibió un regalo en esta campaña.' : null;
    }

    public static function assertEligible(CampaignRegistration $registration, bool $allowPending = false): void
    {
        if ($reason = self::blockReason($registration, $allowPending)) {
            throw ValidationException::withMessages(['registration' => $reason]);
        }
    }

    public function decide(User $actor, CampaignRegistration $entry, array $data): void
    {
        DB::transaction(function () use ($actor, $entry, $data): void {
            self::lock();
            $entry = CampaignRegistration::query()->lockForUpdate()->findOrFail($entry->id);
            $decision = $data['decision'];
            $reason = $data['reason'] ?? null;
            $match = null;

            if (in_array($decision, ['distinct', 'duplicate'], true)) {
                $match = DB::table('municipal_registration_matches')
                    ->where('campaign_registration_id', $entry->id)->whereNull('resolution')
                    ->where('id', $data['match_id'])->first();
                abort_unless($match, 404);
                // Dos registros con el mismo documento son el mismo niño: no se pueden declarar distintos (CR-05).
                $candidate = Child::query()->findOrFail($match->candidate_child_id);
                if ($decision === 'distinct' && $entry->child->rut_hmac !== null && $entry->child->rut_hmac === $candidate->rut_hmac) {
                    throw ValidationException::withMessages(['decision' => 'Los registros tienen el mismo documento: corresponden al mismo niño y solo pueden marcarse como duplicado.']);
                }
                if ($decision === 'duplicate') {
                    $this->linkIdentity($entry->child, Child::query()->findOrFail($match->candidate_child_id));
                    CampaignRegistration::query()->where('child_id', $entry->child_id)
                        ->whereNotIn('status', ['entregado', 'anulado'])->update(['validation_status' => 'duplicate']);
                }
                DB::table('municipal_registration_matches')->where('id', $match->id)->update(['resolution' => $decision]);
                $this->audit->record('child.duplicate_reviewed', $actor, $entry->child, ['decision' => $decision === 'duplicate' ? 'duplicado_confirmado' : 'no_duplicado']);
            } else {
                abort_if(in_array($entry->status, [RegistrationStatus::Delivered, RegistrationStatus::Cancelled], true)
                    || $entry->validation_status === 'duplicate', 409, 'La inscripción no admite este cambio de revisión.');
                if ($decision === 'validated' && (self::unresolvedFor($entry) || $entry->child->municipal_canonical_id !== null)) {
                    throw ValidationException::withMessages(['decision' => 'Resuelve las coincidencias pendientes antes de validar.']);
                }
                $entry->forceFill(['validation_status' => $decision])->save();
            }

            DB::table('municipal_registration_decisions')->insert([
                'campaign_registration_id' => $entry->id, 'actor_id' => $actor->id,
                'municipal_registration_match_id' => $match?->id, 'decision' => $decision, 'reason' => $reason, 'decided_at' => now(),
            ]);
            $this->audit->record('municipal_review.decided', $actor, $entry, ['registration_id' => $entry->id, 'decision' => $decision]);
        }, attempts: 3);
    }

    private function linkIdentity(Child $source, Child $target): void
    {
        $canonical = $target->municipal_canonical_id ?? $target->id;
        if ($canonical === $source->id || $source->municipal_canonical_id !== null
            || Child::query()->where('municipal_canonical_id', $source->id)->exists()
            || DB::table('campaign_effective_awards')->where('child_id', $source->id)->exists()) {
            throw ValidationException::withMessages(['match_id' => 'La vinculación requiere revisión del historial y de las entregas efectivas. Conserva como principal el registro con entrega.']);
        }
        if ($source->rut_hmac !== null && $target->rut_hmac !== null && $source->rut_hmac !== $target->rut_hmac) {
            throw ValidationException::withMessages(['match_id' => 'Los registros tienen RUT diferentes.']);
        }
        $source->forceFill(['municipal_canonical_id' => $canonical])->save();
    }
}
