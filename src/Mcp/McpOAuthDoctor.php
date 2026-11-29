<?php

namespace Sunlit\Foundation\Mcp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Sunlit\Foundation\Doctor\Result;
use Throwable;

/** @internal foundation:doctor checks for MCP OAuth. */
final class McpOAuthDoctor
{
    public static function setup(): Result
    {
        if (! config('foundation.mcp.oauth')) {
            return Result::ok('not used');
        }

        if (! McpOAuth::available()) {
            return Result::fail('MCP_OAUTH is on but laravel/passport or laravel/mcp is missing: composer require laravel/passport laravel/mcp.');
        }

        $problems = [];

        $privateKey = filled(config('passport.private_key')) || is_file(Passport::keyPath('oauth-private.key'));
        $publicKey = filled(config('passport.public_key')) || is_file(Passport::keyPath('oauth-public.key'));
        if (! $privateKey || ! $publicKey) {
            $problems[] = 'no Passport keys (php artisan passport:keys, or PASSPORT_PRIVATE_KEY / PASSPORT_PUBLIC_KEY)';
        }

        if (config('auth.guards.'.McpOAuth::guard().'.driver') !== 'passport') {
            $problems[] = 'auth guard "'.McpOAuth::guard().'" does not use the passport driver';
        }

        if (! str_starts_with(McpOAuth::rootUrl(), 'https://') && ! app()->environment('local', 'testing')) {
            $problems[] = 'APP_URL is not https (Claude only connects to https servers)';
        }

        try {
            if (! Schema::hasTable(Passport::client()->getTable())) {
                $problems[] = 'the oauth tables are missing (php artisan migrate)';
            }
        } catch (Throwable) {
            // The Database check reports connection problems.
        }

        if (! Route::has('mcp.oauth.protected-resource') || ! Route::has('mcp.oauth.register') || ! Route::has('passport.token')) {
            $problems[] = 'discovery routes are missing: register the server with Foundation::mcp() in routes/ai.php';
        }

        return $problems === [] ? Result::ok(McpOAuth::rootUrl()) : Result::fail(ucfirst(implode('; ', $problems)).'.');
    }

    /** Fetch the public discovery document through APP_URL, as Claude would. */
    public static function discovery(): Result
    {
        if (! McpOAuth::enabled()) {
            return Result::ok('not used');
        }

        $url = McpOAuth::rootUrl().'/.well-known/oauth-authorization-server';

        try {
            $response = Http::timeout(5)->acceptJson()->get($url);
        } catch (Throwable $e) {
            return Result::warn("Could not reach {$url} from here: ".class_basename($e).'. Check DNS, the proxy and TRUSTED_PROXIES.');
        }

        if (! $response->ok()) {
            return Result::warn("{$url} answered HTTP {$response->status()}.");
        }

        $issuer = (string) $response->json('issuer');

        return rtrim($issuer, '/') === McpOAuth::rootUrl()
            ? Result::ok()
            : Result::fail("The issuer is {$issuer}, not APP_URL (".McpOAuth::rootUrl().'): clients will refuse it.');
    }
}
