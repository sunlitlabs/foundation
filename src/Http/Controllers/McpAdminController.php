<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Sunlit\Foundation\Mcp\McpOAuth;

/**
 * System admin > AI access: the MCP server address, who may use it, the admin's own tokens and
 * copy-paste instructions for common AI agents (<x-foundation::mcp-connect />).
 */
class McpAdminController
{
    public function __invoke(Request $request): View
    {
        return view('foundation::mcp.admin', [
            'layout' => SystemAdminController::layout(),
            'url' => McpOAuth::serverUrl(),
            'oauth' => McpOAuth::enabled(),
            'oauthAvailable' => McpOAuth::available(),
            'access' => McpOAuth::access(),
            'tokens' => Route::has('foundation.access-tokens.store') && method_exists($request->user(), 'createToken'),
            'connectedApps' => McpOAuth::enabled() && Route::has('foundation.connected-apps.admin'),
        ]);
    }
}
