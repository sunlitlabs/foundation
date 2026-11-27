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

    /** Absolute path inside the package, for stubs and Docker files. */
    public static function path(string $relative = ''): string
    {
        return dirname(__DIR__).($relative === '' ? '' : DIRECTORY_SEPARATOR.ltrim($relative, '/\\'));
    }
}
