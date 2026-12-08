<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'activation_review_required' => $this->activation_review_required,
            'delivery_point_id' => $this->delivery_point_id,
            'can_sign_in' => $this->canSignIn(),
            'must_change_password' => (bool) $this->must_change_password,
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')->values()),
            'direct_permissions' => $this->whenLoaded('permissions', fn () => $this->permissions->pluck('name')->values()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
