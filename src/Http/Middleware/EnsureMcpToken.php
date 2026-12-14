<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunlit\Foundation\Mcp\McpOAuth;
use Sunlit\Foundation\Mcp\McpSettings;
use Symfony\Component\HttpFoundation\Response;

/**
 * On an MCP endpoint, after authentication. An OAuth token must carry the MCP scope. The person
 * must be allowed on this address, and a personal access token needs the "system" ability for the
 * system address, so an everyday token can't run the site.
 */
class EnsureMcpToken
{
    public function handle(Request $request, Closure $next, string $surface = McpSettings::PERSONAL): Response
    {
        $token = $request->user()?->currentAccessToken();
        $oauth = is_object($token) && str_starts_with($token::class, 'Laravel\\Passport\\');

        if ($oauth && method_exists($token, 'can') && ! $token->can(McpOAuth::SCOPE)) {
            return response()->json(['error' => 'insufficient_scope'], 403)->header(
                'WWW-Authenticate',
                'Bearer realm="mcp", error="insufficient_scope", scope="'.McpOAuth::SCOPE.'"'
            );
        }

        if ($surface === McpSettings::SYSTEM) {
            if (! McpOAuth::allowsSystem($request->user())) {
                return $this->denied('Only system admins can use the system address.');
            }

            if (is_object($token) && ! $oauth && method_exists($token, 'can') && ! $token->can(McpOAuth::SYSTEM_ABILITY)) {
                return $this->denied('This token has no system access. Make one with "System access" ticked in Admin → AI access.');
            }
        } elseif (! McpOAuth::allowsPersonal($request->user())) {
            return $this->denied('Your account cannot use this yet.');
        }

        return $next($request);
    }

    private function denied(string $why): Response
    {
        return response()->json(['error' => 'access_denied', 'error_description' => $why], 403);
    }
}
