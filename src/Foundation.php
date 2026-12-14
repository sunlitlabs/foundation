<?php

namespace Sunlit\Foundation;

use Illuminate\Foundation\Configuration\Middleware;

/**
 * Small helpers apps call from bootstrap/app.php, where the container is not booted yet.
 */
final class Foundation
{
    public const PACKAGE = 'sunlitlabs/foundation';

    /**
     * Trust the reverse proxies listed in TRUSTED_PROXIES ("*" for any), so generated links
     * keep https behind a TLS terminator. Unset means no proxy is trusted.
     */
    public static function trustProxies(Middleware $middleware, string $env = 'TRUSTED_PROXIES'): void
    {
        $proxies = self::proxies((string) ($_ENV[$env] ?? $_SERVER[$env] ?? getenv($env) ?: ''));

        if ($proxies !== null) {
            $middleware->trustProxies(at: $proxies);
        }
    }

    /**
     * @return '*'|list<string>|null
     */
    public static function proxies(string $value): string|array|null
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if ($value === '*') {
            return '*';
        }

        return array_values(array_filter(array_map('trim', explode(',', $value)), fn ($p) => $p !== ''));
    }

    /**
     * Register the app's personal MCP server, for routes/ai.php: its normal features, used by each
     * person as themselves. Put no admin tools on it; those go in `foundation.mcp.system_tools`,
     * which the package's system server (/mcp/system) serves. Switches: Admin → AI access.
     *
     * @param  class-string  $server
     */
    public static function mcp(string $path, string $server): \Illuminate\Routing\Route
    {
        return Mcp\McpRoutes::server($path, $server);
    }

    /**
     * Empty since v1.31: the feedback tools are admin work, so the system server lists them itself.
     * Kept so `...Foundation::mcpTools()` in an app's server still loads.
     *
     * @deprecated
     *
     * @return list<class-string>
     */
    public static function mcpTools(): array
    {
        return [];
    }

    /** Absolute path inside the package, for stubs and Docker files. */
    public static function path(string $relative = ''): string
    {
        return dirname(__DIR__).($relative === '' ? '' : DIRECTORY_SEPARATOR.ltrim($relative, '/\\'));
    }
}
