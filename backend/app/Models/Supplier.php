<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = [
        'legal_name', 'is_active',
    ];

    protected $hidden = ['rut_ciphertext', 'rut_hmac', 'contact_email_ciphertext', 'contact_phone_ciphertext'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }
}
