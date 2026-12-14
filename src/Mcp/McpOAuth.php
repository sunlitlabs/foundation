<?php

namespace Sunlit\Foundation\Mcp;

use DateInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Contracts\AuthorizationViewResponse;
use Laravel\Passport\Passport;
use Sunlit\Foundation\Http\Middleware\HardenOAuthRequests;

/**
 * OAuth 2.1 for the app's MCP server(s), on laravel/passport and laravel/mcp.
 * Set up wherever laravel/passport and laravel/mcp are installed; whether it answers is decided
 * by the switches on Admin → AI access (McpSettings).
 */
final class McpOAuth
{
    public const SCOPE = 'mcp:use';

    public const LIMITER = 'foundation-oauth';

    /** The token ability a personal access token needs for the system address. */
    public const SYSTEM_ABILITY = 'system';

    public static function available(): bool
    {
        return class_exists(Passport::class) && class_exists(Registrar::class);
    }

    public static function enabled(): bool
    {
        return self::available()
            && McpSettings::on(McpSettings::OAUTH)
            && (McpSettings::on(McpSettings::PERSONAL) || McpSettings::on(McpSettings::SYSTEM));
    }

    public static function guard(): string
    {
        return (string) config('foundation.mcp.oauth_guard', 'api');
    }

    /** @return list<string> Guards for the MCP endpoint, personal access tokens first. */
    public static function guards(): array
    {
        $guards = array_values(array_filter((array) config('foundation.mcp.guards', ['sanctum'])));

        if (self::enabled() && ! in_array(self::guard(), $guards, true)) {
            // Passport's guard blanks the Authorization header when a token isn't its own,
            // so it must come after Sanctum or personal access tokens would stop working.
            $guards[] = self::guard();
        }

        return $guards;
    }

    /** The public origin, from APP_URL. Discovery and OAuth URLs never trust the request's own host or scheme. */
    public static function rootUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** Register phase: config that Passport reads before it boots (its routes and guard). */
    public static function configure(Repository $config): void
    {
        if (! self::available()) {
            return;
        }

        $guard = (string) $config->get('foundation.mcp.oauth_guard', 'api');
        if (! $config->has("auth.guards.{$guard}")) {
            $config->set("auth.guards.{$guard}", [
                'driver' => 'passport',
                'provider' => (string) $config->get('foundation.mcp.user_provider', 'users'),
            ]);
        }

        $middleware = (array) $config->get('passport.middleware', []);
        foreach (['throttle:'.self::LIMITER, HardenOAuthRequests::class] as $add) {
            if (! in_array($add, $middleware, true)) {
                $middleware[] = $add;
            }
        }
        $config->set('passport.middleware', $middleware);
    }

    /** Boot phase: token lifetimes, the scope, the consent screen and the rate limits. */
    public static function boot(): void
    {
        if (! self::available()) {
            return;
        }

        // Keys are made or loaded only when Passport is about to sign or check a token.
        app()->beforeResolving(\League\OAuth2\Server\AuthorizationServer::class, fn () => McpKeys::ensure());
        app()->beforeResolving(\League\OAuth2\Server\ResourceServer::class, fn () => McpKeys::ensure());

        Passport::tokensExpireIn(new DateInterval('PT'.max(1, (int) config('foundation.mcp.access_token_minutes', 60)).'M'));
        Passport::refreshTokensExpireIn(new DateInterval('P'.max(1, (int) config('foundation.mcp.refresh_token_days', 30)).'D'));
        Registrar::ensureMcpScope();
        // Clients that ask for no scope (most do) get the MCP scope.
        if (Passport::$defaultScope === '') {
            Passport::$defaultScope = self::SCOPE;
        }

        // An app that set its own authorization view keeps it.
        if (! app()->bound(AuthorizationViewResponse::class)) {
            Passport::authorizationView('foundation::oauth.authorize');
        }

        RateLimiter::for(self::LIMITER, function (Request $request) {
            $limits = (array) config('foundation.mcp.throttle', []);
            $key = match (true) {
                $request->routeIs('mcp.oauth.register') => 'register',
                $request->routeIs('passport.token') => 'token',
                default => 'authorize',
            };

            return Limit::perMinute(max(1, (int) ($limits[$key] ?? 60)))->by($key.'|'.$request->ip());
        });
    }

    /** Build URLs for the rest of this request from APP_URL (scheme and host). */
    public static function useCanonicalUrls(): void
    {
        $root = self::rootUrl();

        if ($root === '') {
            return;
        }

        URL::forceRootUrl($root);
        URL::forceScheme((string) (parse_url($root, PHP_URL_SCHEME) ?: 'https'));
    }

    /**
     * Who has authorized which client, one row per user and client, for tokens that can
     * still be used or refreshed.
     *
     * @return Collection<int, object{client_id: string, client_name: string, user_id: int|string, user: mixed, authorized_at: mixed, scopes: list<string>}>
     */
    public static function connections(int|string|null $userId = null): Collection
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable(Passport::token()->getTable())) {
            return collect();
        }

        $tokens = Passport::token()->newQuery();
        $refreshTable = Passport::refreshToken()->getTable();
        $tokenTable = $tokens->getModel()->getTable();
        $now = now();

        $rows = $tokens
            ->with('client')
            ->where('revoked', false)
            ->whereNotNull('user_id')
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
            ->where(fn ($q) => $q->where('expires_at', '>', $now)->orWhereExists(fn ($r) => $r
                ->from($refreshTable)
                ->whereColumn("{$refreshTable}.access_token_id", "{$tokenTable}.id")
                ->where("{$refreshTable}.revoked", false)
                ->where("{$refreshTable}.expires_at", '>', $now)))
            ->latest()
            ->get();

        // Token::user() resolves through the client's provider, so load people from the configured provider instead.
        $userModel = config('auth.providers.'.config('foundation.mcp.user_provider', 'users').'.model');
        $users = $userModel && $rows->isNotEmpty()
            ? $userModel::query()->whereKey($rows->pluck('user_id')->unique()->all())->get()->keyBy(fn ($user) => (string) $user->getKey())
            : collect();

        return $rows
            ->groupBy(fn ($token) => $token->user_id.'|'.$token->client_id)
            ->map(fn (Collection $group) => (object) [
                'client_id' => (string) $group->first()->client_id,
                'client_name' => (string) ($group->first()->client?->name ?? __('Unknown app')),
                'user_id' => $group->first()->user_id,
                'user' => $users->get((string) $group->first()->user_id),
                'authorized_at' => $group->min('created_at'),
                'scopes' => $group->pluck('scopes')->flatten()->unique()->values()->all(),
            ])
            ->values();
    }

    /** Revoke every access and refresh token the user granted the client. Returns the access tokens revoked. */
    public static function revoke(int|string $userId, string $clientId): int
    {
        $tokens = Passport::token()->newQuery()->where('user_id', $userId)->where('client_id', $clientId);

        Passport::refreshToken()->newQuery()
            ->whereIn('access_token_id', (clone $tokens)->pluck('id'))
            ->update(['revoked' => true]);

        return $tokens->where('revoked', false)->update(['revoked' => true]);
    }

    /** Revoke a client for everyone and stop it from getting new tokens. */
    public static function revokeClient(string $clientId): void
    {
        $client = Passport::client()->newQuery()->find($clientId);

        $tokens = Passport::token()->newQuery()->where('client_id', $clientId);
        Passport::refreshToken()->newQuery()->whereIn('access_token_id', (clone $tokens)->pluck('id'))->update(['revoked' => true]);
        $tokens->update(['revoked' => true]);
        Passport::authCode()->newQuery()->where('client_id', $clientId)->update(['revoked' => true]);

        $client?->forceFill(['revoked' => true])->save();
    }

    /** May this person use the personal address: their own features, as themselves? */
    public static function allowsPersonal(?object $user): bool
    {
        return $user !== null
            && McpSettings::on(McpSettings::PERSONAL)
            && (! method_exists($user, 'isApproved') || $user->isApproved());
    }

    /** May this person run the site over MCP? System Admin, or a role given the mcp.use ability. */
    public static function allowsSystem(?object $user): bool
    {
        return $user !== null
            && McpSettings::on(McpSettings::SYSTEM)
            && app(\Sunlit\Foundation\Admin\AdminRoles::class)->can($user, 'mcp.use');
    }

    /** May this person connect an agent at all (make tokens, approve an app)? */
    public static function allows(?object $user): bool
    {
        return self::allowsPersonal($user) || self::allowsSystem($user);
    }

    /**
     * The public address of an MCP server, or null when the app has none. Personal: foundation.mcp.url,
     * else APP_URL plus the path the app gave Foundation::mcp(). Works with cached routes.
     */
    public static function serverUrl(string $surface = McpSettings::PERSONAL): ?string
    {
        $configured = trim((string) config('foundation.mcp.url', ''));

        if ($surface === McpSettings::PERSONAL && $configured !== '') {
            return $configured;
        }

        $marker = \Sunlit\Foundation\Http\Middleware\EnsureMcpToken::class.':'.$surface;

        foreach (\Illuminate\Support\Facades\Route::getRoutes()->getRoutes() as $route) {
            if (in_array($marker, $route->middleware(), true)) {
                return self::rootUrl().'/'.ltrim($route->uri(), '/');
            }
        }

        return null;
    }

    /** Is this route one of the MCP endpoints? */
    public static function isEndpoint(\Illuminate\Routing\Route $route): bool
    {
        foreach ($route->middleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, \Sunlit\Foundation\Http\Middleware\EnsureMcpToken::class)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the System admin > AI access page is registered. */
    public static function adminPageEnabled(): bool
    {
        return (bool) config('foundation.admin.routes') && (bool) config('foundation.mcp.admin_page', true) && class_exists(\Laravel\Mcp\Server::class);
    }

    /** A Blade layout component from config (guest_layout / app_layout) if the app has it, else the package layout. */
    public static function layout(string $which): string
    {
        return self::resolveLayout((string) config("foundation.mcp.{$which}_layout", ''));
    }

    /** A layout component name if the app has it, otherwise the package's plain layout. */
    public static function resolveLayout(string $name): string
    {
        $exists = $name !== '' && (
            class_exists('App\\View\\Components\\'.Str::studly($name))
            || view()->exists('components.'.$name)
            || str_contains($name, '::')
        );

        return $exists ? $name : 'foundation::layout';
    }

    /**
     * May this MCP caller use an ability (for example "write")? No token means a session user, who
     * has every ability. An OAuth token needs the MCP scope, which the user granted for everything
     * their roles allow. A personal access token (Sanctum) needs the ability itself.
     */
    public static function tokenCan(object $user, string $ability): bool
    {
        $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;

        if ($token === null) {
            return true;
        }

        if (str_starts_with($token::class, 'Laravel\\Passport\\')) {
            return method_exists($token, 'can') && $token->can(self::SCOPE);
        }

        return method_exists($user, 'tokenCan') && $user->tokenCan($ability);
    }

    /** Is this a loopback http URI or an https URI on an allowed host? Custom schemes are refused. */
    public static function allowsRedirect(string $uri): bool
    {
        $parts = parse_url($uri);

        if ($parts === false || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) $parts['host']);

        if ($scheme === 'http') {
            return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        }

        if ($scheme !== 'https') {
            return false;
        }

        $allowed = array_map('strtolower', (array) config('foundation.mcp.redirect_hosts', ['*']));

        return in_array('*', $allowed, true) || in_array($host, $allowed, true);
    }
}
