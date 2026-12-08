<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Enums\RegistrationStatus;
use App\Models\Campaign;
use App\Models\CampaignCodeCounter;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\DeliverySchedule;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CampaignRegistrationService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /**
     * @param  string|null  $duplicateJustification  CR-05: la inscripción de un menor ya registrado queda
     *                                               "observada" con su justificación hasta la revisión municipal.
     */
    public function register(User $actor, Campaign $campaign, Child $child, DeliveryPoint $deliveryPoint, bool $portal = false, ?Organization $organization = null, ?string $duplicateJustification = null, int $candidateCount = 0): CampaignRegistration
    {
        $this->assertPermission($actor, $portal ? 'campaign_registrations.create' : 'children.create');

        return DB::transaction(function () use ($actor, $campaign, $child, $deliveryPoint, $portal, $organization, $duplicateJustification, $candidateCount): CampaignRegistration {
            MunicipalRegistrationReview::lock();
            $campaign = Campaign::query()->lockForUpdate()->findOrFail($campaign->getKey());

            if ($campaign->status !== CampaignStatus::Open) {
                throw ValidationException::withMessages(['campaign' => 'La campaña no está abierta para inscripciones.']);
            }

            $deliveryPoint = DeliveryPoint::query()->with('sector')->lockForUpdate()->findOrFail($deliveryPoint->getKey());
            if (! $deliveryPoint->is_active || ! $deliveryPoint->sector?->is_active) {
                throw ValidationException::withMessages(['delivery_point' => 'El punto de entrega no está activo.']);
            }

            $schedule = $deliveryPoint->schedules()->where('campaign_id', $campaign->id)->first();
            if (! $schedule || ! DeliverySchedule::dateAllowed($campaign, $schedule->delivery_date)) {
                throw ValidationException::withMessages(['delivery_point' => 'El punto de entrega requiere una fecha y horario válidos para esta campaña.']);
            }

            $child = Child::query()->lockForUpdate()->findOrFail($child->getKey());
            abort_if($portal && (int) $child->created_by !== (int) $actor->id, 403);

            if ($child->status !== 'active' || $child->municipal_canonical_id !== null || in_array($child->duplicate_review_status, ['pendiente', 'duplicado_confirmado'], true)) {
                throw ValidationException::withMessages(['child' => 'El registro del niño requiere una revisión antes de inscribirlo.']);
            }

            if ($child->sector_id && (int) $child->sector_id !== (int) $deliveryPoint->sector_id) {
                throw ValidationException::withMessages(['delivery_point' => 'El punto de entrega debe pertenecer al sector del niño.']);
            }

            if ($organization && (int) $organization->sector_id !== (int) $deliveryPoint->sector_id) {
                throw ValidationException::withMessages(['organization_id' => 'La organización debe pertenecer al territorio del punto de entrega.']);
            }

            $ageDate = $campaign->starts_on ?? Carbon::today('America/Santiago');
            $age = $ageDate->year - $child->birth_date->year;
            if ($ageDate->format('md') < $child->birth_date->format('md')) {
                $age--;
            }
            if ($age < 0 || $age > 10 || $child->birth_date->greaterThan($ageDate)) {
                throw ValidationException::withMessages(['birth_date' => 'La edad debe estar entre 0 y 10 años a la fecha de inicio de la campaña.']);
            }

            if (CampaignRegistration::query()->where('campaign_id', $campaign->id)->where('child_id', $child->id)->exists()) {
                throw ValidationException::withMessages(['child' => 'El niño ya está inscrito en esta campaña.']);
            }

            $counter = CampaignCodeCounter::query()->firstOrCreate(
                ['campaign_id' => $campaign->id],
                ['last_number' => 0],
            );
            $counter = CampaignCodeCounter::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            $counter->last_number++;
            $counter->save();

            $registration = CampaignRegistration::query()->create([
                'campaign_id' => $campaign->id,
                'child_id' => $child->id,
                'delivery_point_id' => $deliveryPoint->id,
                'organization_id' => $organization?->id,
                'sequence_number' => $counter->last_number,
                'code' => sprintf('NAV-%04d-%06d', $campaign->year, $counter->last_number),
                'status' => RegistrationStatus::Registered,
                'registered_at' => now(),
                'age_reference_on' => $ageDate->toDateString(),
                'validation_status' => $duplicateJustification === null ? 'pending' : 'observed',
                'duplicate_justification' => $duplicateJustification,
                'created_by' => $actor->getKey(),
            ]);

            $this->activityLogger->record('campaign_registration.created', $actor, $registration, [
                'campaign_id' => $campaign->id,
                'child_id' => $child->id,
                'delivery_point_id' => $deliveryPoint->id,
            ]);
            if ($duplicateJustification !== null) {
                $this->activityLogger->record('campaign_registration.duplicate_justified', $actor, $registration, [
                    'candidate_count' => $candidateCount,
                ]);
            }

            return $registration;
        }, attempts: 3);
    }

    public function cancel(User $actor, CampaignRegistration $registration, string $reason): CampaignRegistration
    {
        $this->assertPermission($actor, 'children.create');

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Indica el motivo de anulación.']);
        }

        return DB::transaction(function () use ($actor, $registration, $reason): CampaignRegistration {
            $registration = CampaignRegistration::query()->lockForUpdate()->findOrFail($registration->getKey());

            if (in_array($registration->status, [RegistrationStatus::Delivered, RegistrationStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['registration' => 'La inscripción no se puede anular en su estado actual.']);
            }

            if ($registration->assignments()->where('status', 'reservado')->exists()) {
                throw ValidationException::withMessages(['registration' => 'Libera primero todas las reservas de juguetes.']);
            }

            $registration->forceFill([
                'status' => RegistrationStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => trim($reason),
            ])->save();
            $this->activityLogger->record('campaign_registration.cancelled', $actor, $registration);

            return $registration;
        }, attempts: 3);
    }

    private function assertPermission(User $actor, string $permission): void
    {
        if (! $actor->can($permission)) {
            throw ValidationException::withMessages(['authorization' => 'No tienes autorización para esta operación.']);
        }
    }
}
