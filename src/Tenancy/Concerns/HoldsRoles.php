<?php

namespace Sunlit\Foundation\Tenancy\Concerns;

/**
 * For a tenant member model with a roles() relation. Roles add up: a member holds every
 * permission of every role they have. (Admin bypass and extension checks belong in the
 * tenant's allows(); see ResolvesMemberPermissions.)
 */
trait HoldsRoles
{
    public function hasRole(string $key): bool
    {
        return $this->roles->contains('key', $key);
    }

    /**
     * Every permission from all of the member's roles.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return $this->roles->flatMap(fn ($role) => $role->permissions ?? [])->unique()->values()->all();
    }

    public function hasPermission(string $permission): bool
    {
        return $this->roles->contains(fn ($role) => $role->hasPermission($permission));
    }
}
