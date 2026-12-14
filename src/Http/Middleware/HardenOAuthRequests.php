<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Added to Passport's routes: they answer only while sign-in is switched on, an authorization request must
 * carry a PKCE challenge using S256 ("plain" and no challenge are refused), and the signed-in
 * person must be allowed to connect an agent.
 */
class HardenOAuthRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        // Passport registers its routes itself; with sign-in switched off they answer 404.
        abort_unless(\Sunlit\Foundation\Mcp\McpOAuth::enabled(), 404);

        if ($request->isMethod('GET') && $request->routeIs('passport.authorizations.authorize')) {
            if ($request->query('code_challenge') === null || $request->query('code_challenge_method') !== 'S256') {
                return response()->json([
                    'error' => 'invalid_request',
                    'error_description' => 'PKCE is required: send code_challenge with code_challenge_method=S256.',
                ], 400);
            }

            // Not signed in yet: Passport sends them to log in and back here, and this runs again.
            if ($request->user() !== null && ! \Sunlit\Foundation\Mcp\McpOAuth::allows($request->user())) {
                abort(403, __('Your account cannot connect AI apps to :app. Ask a system admin.', ['app' => config('app.name')]));
            }
        }

        return $next($request);
    }
}
