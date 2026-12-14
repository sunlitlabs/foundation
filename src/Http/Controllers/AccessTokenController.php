<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Personal access tokens (Sanctum) for the MCP server and scripts, behind
 * <x-foundation::access-tokens />. A token is read only or read and write, and its plain
 * text is shown once, right after it is created.
 */
class AccessTokenController
{
    public function store(Request $request): RedirectResponse
    {
        abort_unless(\Sunlit\Foundation\Mcp\McpOAuth::allows($request->user()), 403);

        $validated = $request->validateWithBag('accessToken', [
            'token_name' => ['required', 'string', 'max:100'],
            'can_write' => ['nullable', 'boolean'],
            'can_system' => ['nullable', 'boolean'],
        ]);

        $abilities = $request->boolean('can_write')
            ? (array) config('foundation.mcp.tokens.write_abilities', ['read', 'write'])
            : (array) config('foundation.mcp.tokens.read_abilities', ['read']);

        // System access is opt-in per token, and the only kind worth having while personal access is off.
        $user = $request->user();
        $onlySystem = ! \Sunlit\Foundation\Mcp\McpOAuth::allowsPersonal($user);
        if (\Sunlit\Foundation\Mcp\McpOAuth::allowsSystem($user) && ($onlySystem || $request->boolean('can_system'))) {
            $abilities[] = \Sunlit\Foundation\Mcp\McpOAuth::SYSTEM_ABILITY;
        }

        $plain = $request->user()->createToken($validated['token_name'], array_values($abilities))->plainTextToken;

        return $this->back()->with('foundation.access_token', $plain);
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        $request->user()->tokens()->whereKey($token)->delete();

        return $this->back()->with('status', 'access-token-revoked');
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(strtok(url()->previous(), '#').'#access-tokens');
    }
}
