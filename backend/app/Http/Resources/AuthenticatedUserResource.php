<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AuthenticatedUserResource extends UserResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'registration_general_view' => $this->resource->can('registrations.general.view'),
            'registration_general_create' => $this->resource->can('registrations.general.create'),
            'permissions' => $this->resource->operationalPermissions() ?? $this->getAllPermissions()->pluck('name')->values(),
        ];
    }
}
