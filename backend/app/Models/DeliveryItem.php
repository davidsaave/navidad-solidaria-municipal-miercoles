<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryItem extends Model
{
    protected $fillable = ['delivery_id', 'campaign_registration_id', 'toy_assignment_id', 'quantity', 'toy_name_snapshot', 'toy_sku_snapshot'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ToyAssignment::class, 'toy_assignment_id');
    }
}
