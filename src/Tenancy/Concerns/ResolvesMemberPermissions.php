<?php

namespace Sunlit\Foundation\Tenancy\Concerns;

use Sunlit\Foundation\Extensions\ExtensionManager;
use Sunlit\Foundation\Tenancy\PermissionRegistry;

/**
 * allows() for a tenant model. The model provides memberFor($user) (returning a member with
 * `is_admin` and hasPermission(), or null) and extensionManager().
 *
 * A permission that belongs to an extension is held by nobody while the extension is
 * disabled for this tenant. Otherwise admins hold everything and members hold what their
 * roles grant.
 */
trait ResolvesMemberPermissions
{
    abstract protected function extensionManager(): ExtensionManager;

    public function allows($user, string $permission): bool
    {
        $member = $this->memberFor($user);

        if (! $member) {
            return false;
        }

        $extension = app(PermissionRegistry::class)->extensionOf($permission);

        if ($extension !== null && ! $this->extensionManager()->isEnabled($this, $extension)) {
            return false;
        }

        if ($member->is_admin) {
            return true;
        }

        return $member->hasPermission($permission);
    }
}
