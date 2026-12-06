<?php

namespace Sunlit\Foundation\Tenancy\Concerns;

/**
 * For a tenant member model with a roles() relation. Roles add up: a member holds every
 * permission of every role they have, and of the roles those sit under when roles form a
 * hierarchy (see HasRolePermissions). (Admin bypass and extension checks belong in the
 * tenant's allows(); see ResolvesMemberPermissions.)
 */
trait HoldsRoles
{
    /**
     * Whether they hold the role with this key, or one that sits under it (a Babysitter is
     * Staff when Babysitter's parent is Staff).
     */
    public function hasRole(string $key): bool
    {
        return $this->roles->contains(
            fn ($role) => $role->key === $key || (method_exists($role, 'isOrInherits') && $role->isOrInherits($key)),
        );
    }

    /**
     * Every permission from all of the member's roles.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return $this->roles
            ->flatMap(fn ($role) => method_exists($role, 'effectivePermissions') ? $role->effectivePermissions() : ($role->permissions ?? []))
            ->unique()->values()->all();
    }

    public function hasPermission(string $permission): bool
    {
        return $this->roles->contains(fn ($role) => $role->hasPermission($permission));
    }
}
