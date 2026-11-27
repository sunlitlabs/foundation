<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only site admins may pass. Others get foundation.admin.deny_status (404 by default, so the
 * admin area stays unadvertised). Alias: "admin".
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            $request->user() !== null && Gate::forUser($request->user())->allows(config('foundation.admin.gate', 'admin')),
            (int) config('foundation.admin.deny_status', 404),
        );

        return $next($request);
    }
}
