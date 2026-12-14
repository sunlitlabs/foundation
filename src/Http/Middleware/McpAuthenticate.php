<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Sunlit\Foundation\Mcp\McpOAuth;

/**
 * Laravel's auth middleware, with the guards chosen per request: personal access tokens always,
 * OAuth tokens while sign-in is switched on in Admin → AI access.
 */
class McpAuthenticate extends Authenticate
{
    public function handle($request, Closure $next, ...$guards)
    {
        return parent::handle($request, $next, ...McpOAuth::guards());
    }
}
