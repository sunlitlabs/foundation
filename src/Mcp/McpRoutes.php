<?php

namespace Sunlit\Foundation\Mcp;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Laravel\Mcp\Facades\Mcp;
use Sunlit\Foundation\Http\Controllers\OAuthRegisterController;
use Sunlit\Foundation\Http\Middleware\EnsureMcpToken;

/** @internal Use Foundation::mcp(). */
final class McpRoutes
{
    /** @param class-string $server */
    public static function server(string $path, string $server): Route
    {
        if (McpOAuth::enabled()) {
            self::oauth();
        }

        return Mcp::web($path, $server)->middleware([
            'auth:'.implode(',', McpOAuth::guards()),
            EnsureMcpToken::class,
            'throttle:'.max(1, (int) config('foundation.mcp.throttle.mcp', 120)).',1',
        ]);
    }

    /** Discovery documents and dynamic registration; Passport adds /oauth/authorize and /oauth/token. */
    public static function oauth(): void
    {
        if (Router::has('mcp.oauth.register')) {
            return;
        }

        Router::post(trim((string) config('passport.path', 'oauth'), '/').'/register', OAuthRegisterController::class)
            ->middleware('throttle:'.McpOAuth::LIMITER)
            ->name('mcp.oauth.register');

        Mcp::oauthRoutes(trim((string) config('passport.path', 'oauth'), '/'), registration: false);
    }
}
