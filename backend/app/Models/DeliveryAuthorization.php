<?php

namespace App\Models;

use App\Enums\AuthorizationMethod;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class DeliveryAuthorization extends Model
{
    protected $fillable = [
        'campaign_registration_id', 'authorizing_guardian_id', 'method', 'authorized_person_name',
        'authorized_person_rut_ciphertext', 'authorized_person_rut_hmac', 'code_hmac', 'failed_attempts', 'expires_at', 'locked_at', 'consumed_at',
        'documented_by', 'documented_at', 'documentation_reference', 'issued_by', 'revoked_at',
    ];

    protected $hidden = ['code_hmac', 'authorized_person_rut_ciphertext', 'authorized_person_rut_hmac'];

    protected function casts(): array
    {
        return [
            'method' => AuthorizationMethod::class,
            'failed_attempts' => 'integer',
            'expires_at' => 'immutable_datetime', 'locked_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime', 'documented_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    protected function expiresAt(): Attribute
    {
        // The existing PostgreSQL column stores whole seconds.
        return Attribute::make(set: fn ($value) => $value === null
            ? null
            : Carbon::parse($value)->utc()->startOfSecond()->toISOString());
    }

    public function hasExpired(): bool
    {
        return $this->expires_at?->lessThanOrEqualTo(now()) ?? false;
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(CampaignRegistration::class, 'campaign_registration_id');
    }

    public function authorizingGuardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class, 'authorizing_guardian_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }
}
