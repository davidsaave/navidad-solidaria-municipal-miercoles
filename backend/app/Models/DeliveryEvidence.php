<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryEvidence extends Model
{
    public $timestamps = false;

    protected $fillable = ['delivery_id', 'storage_key', 'sha256', 'mime_type', 'size_bytes', 'uploaded_by', 'created_at'];

    protected $hidden = ['storage_key', 'sha256'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
