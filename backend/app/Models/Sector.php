<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sector extends Model
{
    protected $fillable = ['code', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class);
    }

    public function deliveryPoints(): HasMany
    {
        return $this->hasMany(DeliveryPoint::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(Child::class);
    }
}
