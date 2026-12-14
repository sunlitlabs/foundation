<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunlit\Foundation\Mcp\McpOAuth;
use Sunlit\Foundation\Mcp\McpSettings;
use Symfony\Component\HttpFoundation\Response;

/** 404 for an MCP address (or the sign-in routes) that is switched off in Admin → AI access. */
class RequireMcpSurface
{
    public function handle(Request $request, Closure $next, string $surface): Response
    {
        $on = $surface === McpSettings::OAUTH ? McpOAuth::enabled() : McpSettings::on($surface);

        if (! $on) {
            return response()->json([
                'error' => 'not_found',
                'error_description' => 'This is switched off. A system admin can turn it on in Admin → AI access.',
            ], 404);
        }

        return $next($request);
    }
}
