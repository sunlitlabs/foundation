<?php

namespace Sunlit\Foundation\Mcp;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Laravel\Mcp\Facades\Mcp;
use Sunlit\Foundation\Http\Controllers\OAuthRegisterController;
use Sunlit\Foundation\Http\Middleware\EnsureMcpToken;
use Sunlit\Foundation\Http\Middleware\McpAuthenticate;
use Sunlit\Foundation\Http\Middleware\RequireMcpSurface;

/**
 * @internal Use Foundation::mcp().
 *
 * Every route is registered whatever the switches say (so route caching works and flipping a
 * switch needs no deploy); middleware decides per request.
 */
final class McpRoutes
{
    /** @param class-string $server */
    public static function server(string $path, string $server, string $surface = McpSettings::PERSONAL): Route
    {
        if (McpOAuth::available()) {
            self::oauth();
        }

        return Mcp::web($path, $server)->middleware([
            RequireMcpSurface::class.':'.$surface,
            McpAuthenticate::class,
            EnsureMcpToken::class.':'.$surface,
            'throttle:'.max(1, (int) config('foundation.mcp.throttle.mcp', 120)).',1',
        ]);
    }

    /** Discovery documents and dynamic registration; Passport adds /oauth/authorize and /oauth/token. */
    public static function oauth(): void
    {
        // Names set after a route is added are only looked up once refreshed.
        Router::getRoutes()->refreshNameLookups();

        if (Router::has('mcp.oauth.register')) {
            return;
        }

        $prefix = trim((string) config('passport.path', 'oauth'), '/');

        Router::middleware(RequireMcpSurface::class.':'.McpSettings::OAUTH)->group(function () use ($prefix) {
            Router::post($prefix.'/register', OAuthRegisterController::class)
                ->middleware('throttle:'.McpOAuth::LIMITER)
                ->name('mcp.oauth.register');

            Mcp::oauthRoutes($prefix, registration: false);
        });
    }
}
