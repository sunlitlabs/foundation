<?php

namespace Sunlit\Foundation\Admin;

/**
 * One admin level. Roles form a tree: a role "reports to" the one above it, holds everything the
 * roles beneath it hold, and may manage (assign and remove) the roles beneath it.
 */
final class AdminRole
{
    /**
     * @param  list<string>  $abilities  what this role grants itself; "*" is everything
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly array $abilities = [],
        public readonly ?string $reportsTo = null,
        public readonly ?string $description = null,
        public readonly bool $custom = false,
        /** A role from code whose name, abilities or place an admin has changed on the Roles page. */
        public readonly bool $overridden = false,
    ) {}
}
