<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Sunlit\Foundation\Mcp\McpOAuth;
use Sunlit\Foundation\Mcp\McpSettings;
use Sunlit\Foundation\Support\Toast;

/**
 * Admin → AI access: the switches for personal and system access and for sign-in, the server
 * addresses, the admin's own tokens and copy-paste instructions for common AI agents.
 */
class McpAdminController
{
    public function show(Request $request): View
    {
        return view('foundation::mcp.admin', [
            'layout' => SystemAdminController::layout(),
            'personalUrl' => McpOAuth::serverUrl(McpSettings::PERSONAL),
            'systemUrl' => McpOAuth::serverUrl(McpSettings::SYSTEM),
            'personal' => McpSettings::on(McpSettings::PERSONAL),
            'system' => McpSettings::on(McpSettings::SYSTEM),
            'signIn' => McpSettings::on(McpSettings::OAUTH),
            'oauth' => McpOAuth::enabled(),
            'insecure' => ! str_starts_with(McpOAuth::rootUrl(), 'https://'),
            'tokens' => McpOAuth::allows($request->user()) && Route::has('foundation.access-tokens.store') && method_exists($request->user(), 'createToken'),
            'connectedApps' => McpOAuth::available() && Route::has('foundation.connected-apps.admin'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // An unticked box sends nothing, so every switch is read from the one form that holds them all.
        if (McpOAuth::serverUrl(McpSettings::PERSONAL) !== null) {
            McpSettings::set(McpSettings::PERSONAL, $request->boolean('personal'));
        }
        McpSettings::set(McpSettings::SYSTEM, $request->boolean('system'));
        McpSettings::set(McpSettings::OAUTH, $request->boolean('oauth'));

        Toast::flash(__('Saved.'));

        return redirect()->route('foundation.admin.mcp');
    }
}
