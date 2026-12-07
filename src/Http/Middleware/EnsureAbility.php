<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunlit\Foundation\Admin\AdminRoles;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only admins whose role grants one of the listed abilities may pass: "ability:tickets.view" or
 * "ability:tickets.reply,tickets.manage" (any of them). "ability:panel" means any admin role at all.
 * Others get foundation.admin.deny_status (404 by default). Alias: "ability".
 */
class EnsureAbility
{
    public function __construct(private AdminRoles $roles) {}

    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $user = $request->user();

        $allowed = $user !== null && collect($abilities ?: ['panel'])->contains(fn (string $ability) => $this->roles->can($user, $ability));

        abort_unless($allowed, (int) config('foundation.admin.deny_status', 404));

        return $next($request);
    }
}
