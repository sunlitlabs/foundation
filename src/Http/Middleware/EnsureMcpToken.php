<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunlit\Foundation\Mcp\McpOAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * On an MCP endpoint, after authentication: an OAuth token must carry the MCP scope.
 * Personal access tokens (Sanctum) pass as before. With foundation.mcp.access "admins" (the
 * default) only system admins get through.
 */
class EnsureMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (is_object($token) && str_starts_with($token::class, 'Laravel\\Passport\\') && method_exists($token, 'can') && ! $token->can(McpOAuth::SCOPE)) {
            return response()->json(['error' => 'insufficient_scope'], 403)->header(
                'WWW-Authenticate',
                'Bearer realm="mcp", error="insufficient_scope", scope="'.McpOAuth::SCOPE.'"'
            );
        }

        if (! McpOAuth::allows($request->user())) {
            return response()->json([
                'error' => 'access_denied',
                'error_description' => 'Only system admins can use this MCP server.',
            ], 403);
        }

        return $next($request);
    }
}
