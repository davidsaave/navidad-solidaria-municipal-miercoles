<?php

namespace App\Models;

use App\Enums\RegistrationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CampaignRegistration extends Model
{
    protected $fillable = [
        'campaign_id', 'child_id', 'delivery_point_id', 'organization_id', 'sequence_number', 'code', 'status',
        'registered_at', 'cancelled_at', 'cancellation_reason', 'created_by', 'age_reference_on', 'validation_status',
        'duplicate_justification',
    ];

    protected function casts(): array
    {
        return [
            'sequence_number' => 'integer',
            'status' => RegistrationStatus::class,
            'registered_at' => 'immutable_datetime',
            'age_reference_on' => 'immutable_date',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function ageAtCampaignReference(): int
    {
        $reference = $this->age_reference_on ?? $this->campaign->starts_on ?? $this->registered_at->setTimezone('America/Santiago');
        $birth = $this->child->birth_date;

        return $reference->year - $birth->year - (int) ($reference->format('md') < $birth->format('md'));
    }

    public function ageGroup(): ?string
    {
        $age = $this->ageAtCampaignReference();

        return match (true) {
            $age >= 0 && $age <= 3 => '0-3',
            $age >= 4 && $age <= 7 => '4-7',
            $age >= 8 && $age <= 10 => '8-10',
            default => null,
        };
    }

    public function scopeWithUnresolvedMunicipalMatches(Builder $query): Builder
    {
        return $query->whereExists(function ($matches): void {
            $matches->selectRaw('1')->from('municipal_registration_matches as m')
                ->join('campaign_registrations as source', 'source.id', '=', 'm.campaign_registration_id')
                ->whereNull('m.resolution')
                ->where(fn ($side) => $side->whereColumn('source.child_id', 'campaign_registrations.child_id')
                    ->orWhereColumn('m.candidate_child_id', 'campaign_registrations.child_id'));
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function scopeVisibleInPortal(Builder $query, User $actor): Builder
    {
        return $query->where(function (Builder $visible) use ($actor): void {
            $visible->where(fn (Builder $legacy) => $legacy->whereNull('organization_id')->where('created_by', $actor->id));
            if ($actor->requiresOrganizationForRegistration()) {
                $visible->orWhereIn('organization_id', $actor->authorizedOrganizations()
                    ->where('is_active', true)->whereHas('sector', fn (Builder $sector) => $sector->where('is_active', true))
                    ->select('organizations.id'));
            }
        });
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }

    public function deliveryPoint(): BelongsTo
    {
        return $this->belongsTo(DeliveryPoint::class);
    }

    public function pickupDetails(): array
    {
        $point = $this->deliveryPoint;
        $schedule = $point->schedules->firstWhere('campaign_id', $this->campaign_id);

        return [
            'name' => $point->name,
            'address' => $point->address,
            'schedule' => $schedule?->publicDetails(),
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function latestRejectionRequest(): HasOne
    {
        return $this->hasOne(RegistrationRejectionRequest::class)->latestOfMany();
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ToyAssignment::class);
    }

    public function authorizations(): HasMany
    {
        return $this->hasMany(DeliveryAuthorization::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function currentDelivery(): HasOne
    {
        return $this->hasOne(Delivery::class)->where('status', 'entregada');
    }
}
