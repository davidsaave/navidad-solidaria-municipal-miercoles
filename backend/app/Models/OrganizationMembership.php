<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationMembership extends Model
{
    public $timestamps = false;

    protected $fillable = ['organization_id', 'user_id', 'granted_by', 'granted_at', 'revoked_by', 'revoked_at'];
}
