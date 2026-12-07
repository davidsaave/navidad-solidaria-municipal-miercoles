<?php

namespace App\Models;

use App\Enums\InventoryMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'inventory_balance_id', 'movement_type', 'on_hand_delta', 'reserved_delta', 'on_hand_after',
        'reserved_after', 'purchase_receipt_item_id', 'toy_assignment_id', 'delivery_id',
        'reversal_of_movement_id', 'idempotency_key', 'reason', 'created_by', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'movement_type' => InventoryMovementType::class,
            'on_hand_delta' => 'integer', 'reserved_delta' => 'integer',
            'on_hand_after' => 'integer', 'reserved_after' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function inventoryBalance(): BelongsTo
    {
        return $this->belongsTo(InventoryBalance::class);
    }

    public function purchaseReceiptItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceiptItem::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ToyAssignment::class, 'toy_assignment_id');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_movement_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
