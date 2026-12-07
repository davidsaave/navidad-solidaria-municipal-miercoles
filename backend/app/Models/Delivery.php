<?php

namespace App\Models;

use App\Enums\DeliveryRecipientType;
use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Delivery extends Model
{
    protected $fillable = [
        'campaign_registration_id', 'child_id', 'status', 'recipient_type', 'receiver_guardian_id', 'receiver_guardian_link_id',
        'delivery_authorization_id', 'recipient_name_snapshot', 'delivered_by', 'delivered_at',
        'voided_by', 'void_approved_by', 'voided_at', 'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class, 'recipient_type' => DeliveryRecipientType::class,
            'delivered_at' => 'immutable_datetime', 'voided_at' => 'immutable_datetime',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(CampaignRegistration::class, 'campaign_registration_id');
    }

    public function receiverGuardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class, 'receiver_guardian_id');
    }

    public function authorization(): BelongsTo
    {
        return $this->belongsTo(DeliveryAuthorization::class, 'delivery_authorization_id');
    }

    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(DeliveryReceipt::class);
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(DeliveryEvidence::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }
}
