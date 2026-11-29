<?php

namespace Sunlit\Foundation\Tenancy\Concerns;

/**
 * For a tenant role model with an array-cast `permissions` column.
 */
trait HasRolePermissions
{
    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions ?? [], true);
    }
}
