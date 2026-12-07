<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationRejectionRequest extends Model
{
    public const PENDING = 'pendiente';

    public const APPROVED = 'aprobada';

    public const DENIED = 'denegada';

    public $timestamps = false;

    protected $fillable = ['campaign_registration_id', 'requester_id', 'reason', 'status', 'requested_at'];

    protected $hidden = ['reason', 'justification'];

    protected function casts(): array
    {
        return [
            'reason' => 'encrypted',
            'justification' => 'encrypted',
            'requested_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(CampaignRegistration::class, 'campaign_registration_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
