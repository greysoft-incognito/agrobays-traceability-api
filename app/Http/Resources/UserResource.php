<?php

namespace App\Http\Resources;

use App\Core\Tenancy\TenantContext;
use Illuminate\Http\Request;

class UserResource extends ApiResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $iam_admin = $request?->user()?->hasAnyRole(config('permission-defs.admin_roles', [])) ||
            $this->hasAnyPermission(['manage-users', 'manage-admins']) ||
            false;

        $previleged = auth()?->id() === $this->id || $iam_admin;

        $permissions = [];
        if ($previleged) {
            $permQuery = $this->getPermissionsViaRoles()->pluck('name')->unique();
            $permissions = $permQuery->count() ? $permQuery->values() : $this->getPermissionNames();
        }

        $tenant = app(TenantContext::class)->tenant() ?? $this->currentTenant;

        return [
            'id' => $this->id,
            'name' => $this->fullname,
            'initials' => str($this->firstname)->substr(0, 1)->append(str($this->lastname)->substr(0, 1))->upper()->toString(),
            'access_level' => $tenant ? $this->accessLevelIn($tenant)?->value : null,
            'tenant' => $tenant ? new TenantResource($tenant) : null,
            'username' => $this->username,
            'firstname' => $this->firstname,
            'lastname' => $this->lastname,
            'image' => $this->files['image'],
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'country' => $this->country,
            'state' => $this->state,
            'city' => $this->city,
            'email_verified_at' => $this->email_verified_at,
            'phone_verified_at' => $this->phone_verified_at,
            'deleting_at' => $this->whenNotNull($this->deleting_at),
            'last_attempt' => $this->last_attempt,
            $this->mergeWhen($previleged, fn () => [
                /** Whether the user may change platform settings and manage all accounts. */
                'platform_admin' => $this->isPlatformAdmin(),
                'roles' => $this->getRoleNames(),
                'permissions' => $permissions,
            ]),
            'user_data' => $this->data,
            'access_data' => $this->access_data,
        ];
    }
}
