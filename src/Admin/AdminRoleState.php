<?php

namespace Sunlit\Foundation\Admin;

/**
 * What AdminRoles has worked out so far. Bound as a scoped instance, so it is forgotten after every
 * request and queued job: a long-running worker never keeps a stale answer to "who holds which role".
 *
 * @internal
 */
final class AdminRoleState
{
    /** @var array<string, AdminRole>|null */
    public ?array $all = null;

    /** @var array<string, list<string>> */
    public array $held = [];

    public ?bool $enabled = null;
}
