<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryBalance extends Model
{
    protected $fillable = ['toy_id', 'delivery_point_id', 'on_hand_quantity', 'reserved_quantity'];

    protected $appends = ['available_quantity'];

    public function scopeAvailableForAge(Builder $query, int $pointId, int $age): Builder
    {
        return $query->where('delivery_point_id', $pointId)
            ->whereColumn('on_hand_quantity', '>', 'reserved_quantity')
            ->whereRelation('deliveryPoint', 'is_active', true)
            ->whereHas('toy', fn ($toy) => $toy->where('is_active', true)
                ->where(fn ($toy) => $toy->whereNull('recommended_age_min')->orWhere('recommended_age_min', '<=', $age))
                ->where(fn ($toy) => $toy->whereNull('recommended_age_max')->orWhere('recommended_age_max', '>=', $age)));
    }

    public function getAvailableQuantityAttribute(): int
    {
        return $this->on_hand_quantity - $this->reserved_quantity;
    }

    protected function casts(): array
    {
        return ['on_hand_quantity' => 'integer', 'reserved_quantity' => 'integer', 'minimum_quantity' => 'integer'];
    }

    public function toy(): BelongsTo
    {
        return $this->belongsTo(Toy::class);
    }

    public function deliveryPoint(): BelongsTo
    {
        return $this->belongsTo(DeliveryPoint::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ToyAssignment::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }
}
