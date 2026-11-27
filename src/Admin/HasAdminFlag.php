<?php

namespace Sunlit\Foundation\Admin;

/**
 * Adds isAdmin() to a user model, answered by the shared Admins resolver.
 */
trait HasAdminFlag
{
    public function isAdmin(): bool
    {
        return app(Admins::class)->check($this);
    }
}
