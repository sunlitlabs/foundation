<?php

namespace Sunlit\Foundation\Tenancy\Concerns;

/**
 * For a tenant role model with an array-cast `permissions` column.
 *
 * Roles can form a hierarchy: give the model a `parent()` relation (a belongs-to the same model,
 * usually over a nullable `parent_id`) and a role also holds everything its parents grant. A
 * Babysitter under Staff has Staff's permissions plus its own. Without a `parent()` relation,
 * behaviour is as before. A loop in the chain, or one deeper than ten, stops quietly.
 */
trait HasRolePermissions
{
    /** The most parents followed, so a bad chain cannot run on. */
    protected const MAX_ROLE_DEPTH = 10;

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->effectivePermissions(), true);
    }

    /**
     * This role's own permissions plus every parent's.
     *
     * @return list<string>
     */
    public function effectivePermissions(): array
    {
        $all = [];

        foreach ($this->roleChain() as $role) {
            $all = [...$all, ...($role->permissions ?? [])];
        }

        return array_values(array_unique($all));
    }

    /**
     * This role, then its parent, then that one's parent, and so on.
     *
     * @return list<static>
     */
    public function roleChain(): array
    {
        $chain = [$this];
        $seen = [$this->getKey() ?? spl_object_id($this)];
        $role = $this;

        while (count($chain) <= self::MAX_ROLE_DEPTH && method_exists($role, 'parent') && ($parent = $role->parent)) {
            if (in_array($parent->getKey(), $seen, true)) {
                break;
            }

            $chain[] = $parent;
            $seen[] = $parent->getKey();
            $role = $parent;
        }

        return $chain;
    }

    /**
     * Whether this role is the one with that key, or sits under it.
     */
    public function isOrInherits(string $key): bool
    {
        foreach ($this->roleChain() as $role) {
            if ($role->key === $key) {
                return true;
            }
        }

        return false;
    }
}
