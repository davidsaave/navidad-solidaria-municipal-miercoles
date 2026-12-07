<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Toy extends Model
{
    protected $fillable = [
        'toy_category_id', 'sku', 'name', 'description', 'recommended_age_min', 'recommended_age_max',
        'recommended_sex', 'unit_cost', 'is_active',
    ];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return ['recommended_age_min' => 'integer', 'recommended_age_max' => 'integer', 'unit_cost' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ToyCategory::class, 'toy_category_id');
    }

    public function inventoryBalances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class);
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }
}
