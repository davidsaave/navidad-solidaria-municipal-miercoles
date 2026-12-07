<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ToyAssignment extends Model
{
    protected $fillable = [
        'campaign_registration_id', 'delivery_point_id', 'inventory_balance_id', 'quantity', 'status',
        'assigned_by', 'cancelled_by', 'reserved_at', 'cancelled_at', 'cancellation_reason', 'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer', 'status' => AssignmentStatus::class,
            'reserved_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime', 'delivered_at' => 'immutable_datetime',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(CampaignRegistration::class, 'campaign_registration_id');
    }

    public function inventoryBalance(): BelongsTo
    {
        return $this->belongsTo(InventoryBalance::class);
    }

    public function deliveryPoint(): BelongsTo
    {
        return $this->belongsTo(DeliveryPoint::class);
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function deliveryItems(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }
}
