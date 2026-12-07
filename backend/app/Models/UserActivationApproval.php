<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserActivationApproval extends Model
{
    // These columns are timestamptz. Send the offset so PostgreSQL preserves the instant.
    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['approved_by', 'identity_fingerprint', 'reference', 'expires_at', 'revoked_at'];

    protected $hidden = ['identity_fingerprint', 'reference'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
