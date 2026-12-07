<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryReceipt extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'delivery_id', 'receipt_uuid', 'registration_code_snapshot', 'child_name_snapshot',
        'recipient_name_snapshot', 'recipient_type', 'staff_name_snapshot', 'delivered_at',
        'items_snapshot', 'signature_storage_key', 'signature_mime_type', 'signature_sha256', 'created_by', 'created_at',
    ];

    protected $hidden = ['signature_storage_key', 'signature_sha256'];

    protected function casts(): array
    {
        return ['items_snapshot' => 'array', 'delivered_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
