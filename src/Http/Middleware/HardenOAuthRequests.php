<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Added to Passport's routes when foundation.mcp.oauth is on: an authorization request must
 * carry a PKCE challenge using S256 ("plain" and no challenge are refused), and the signed-in
 * person must be allowed to use the MCP server (foundation.mcp.access).
 */
class HardenOAuthRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->routeIs('passport.authorizations.authorize')) {
            if ($request->query('code_challenge') === null || $request->query('code_challenge_method') !== 'S256') {
                return response()->json([
                    'error' => 'invalid_request',
                    'error_description' => 'PKCE is required: send code_challenge with code_challenge_method=S256.',
                ], 400);
            }

            // Not signed in yet: Passport sends them to log in and back here, and this runs again.
            if ($request->user() !== null && ! \Sunlit\Foundation\Mcp\McpOAuth::allows($request->user())) {
                abort(403, __('Only system admins can connect AI apps to :app.', ['app' => config('app.name')]));
            }        }

        return $next($request);
    }
}
