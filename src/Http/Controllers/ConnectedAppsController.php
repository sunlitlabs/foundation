<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Passport\Passport;
use Sunlit\Foundation\Mcp\McpOAuth;

/**
 * Apps (Claude connectors and other OAuth clients) that can act for a user. Each user
 * revokes their own; admins see and revoke everyone's and can block a client outright.
 */
class ConnectedAppsController
{
    /** The signed-in user's own connections (also shown by <x-foundation::connected-apps />). */
    public function index(Request $request): View
    {
        return view('foundation::oauth.connections', [
            'connections' => McpOAuth::connections($request->user()->getAuthIdentifier()),
        ]);
    }

    public function destroy(Request $request, string $client): RedirectResponse
    {
        McpOAuth::revoke($request->user()->getAuthIdentifier(), $client);

        return back()->with('status', 'connected-app-revoked');
    }

    public function admin(): View
    {
        $clients = Passport::client()->newQuery()
            ->withCount(['tokens as active_tokens_count' => fn ($q) => $q->where('revoked', false)->where('expires_at', '>', now())])
            ->latest()
            ->get();

        return view('foundation::oauth.admin', [
            'connections' => McpOAuth::connections(),
            'clients' => $clients,
        ]);
    }

    public function adminRevoke(string $client, string $user): RedirectResponse
    {
        McpOAuth::revoke($user, $client);

        return back()->with('status', 'connected-app-revoked');
    }

    public function adminRevokeClient(string $client): RedirectResponse
    {
        McpOAuth::revokeClient($client);

        return back()->with('status', 'connected-app-blocked');
    }
}
