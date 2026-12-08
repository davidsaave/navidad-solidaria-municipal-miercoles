<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guardian extends Model
{
    protected $fillable = [
        'first_name', 'last_name', 'second_last_name', 'rut_ciphertext', 'rut_hmac',
        'phone_ciphertext', 'email_ciphertext', 'is_active', 'without_run',
    ];

    protected $hidden = ['rut_ciphertext', 'rut_hmac', 'phone_ciphertext', 'email_ciphertext'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'without_run' => 'boolean'];
    }

    public function children(): BelongsToMany
    {
        return $this->belongsToMany(Child::class, 'child_guardians')
            ->withPivot(['relationship', 'is_primary', 'authorized_to_collect', 'ended_at', 'created_by'])
            ->withTimestamps();
    }

    public function deliveryAuthorizations(): HasMany
    {
        return $this->hasMany(DeliveryAuthorization::class, 'authorizing_guardian_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'receiver_guardian_id');
    }
}
