<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController as McpRegisterController;
use Sunlit\Foundation\Mcp\McpOAuth;

/**
 * Dynamic client registration (RFC 7591) with foundation's redirect rules: https on an
 * allowed host, or http on a loopback address. Everything else is refused before
 * laravel/mcp creates the public (PKCE) client.
 */
class OAuthRegisterController extends McpRegisterController
{
    public function __invoke(Request $request): JsonResponse
    {
        foreach ((array) $request->input('redirect_uris', []) as $uri) {
            if (! is_string($uri) || ! McpOAuth::allowsRedirect($uri)) {
                return response()->json([
                    'error' => 'invalid_redirect_uri',
                    'error_description' => 'Redirect URIs must use https, or http on localhost / 127.0.0.1 / [::1].',
                ], 400);
            }
        }

        // Our rule above replaces laravel/mcp's domain list for this request.
        config(['mcp.redirect_domains' => ['*']]);

        return parent::__invoke($request);
    }
}
