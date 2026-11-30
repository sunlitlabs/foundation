<?php

namespace Sunlit\Foundation\Support;

use Illuminate\Support\Facades\URL;
use Sunlit\Foundation\Doctor\Result;

/**
 * When APP_URL is https, build every link (pages, Vite's CSS and JS, mail) from it. Behind a proxy
 * that forwards plain http with TRUSTED_PROXIES unset, Laravel would otherwise write http:// asset
 * links, which browsers block on an https page, so the page shows with no CSS.
 * Turn off with foundation.url.force_app_url (FOUNDATION_FORCE_APP_URL=false).
 */
final class PublicUrl
{
    public static function apply(): void
    {
        if (! self::forced()) {
            return;
        }

        URL::forceRootUrl(self::appUrl());
        URL::forceScheme('https');
    }

    public static function forced(): bool
    {
        return (bool) config('foundation.url.force_app_url', true) && str_starts_with(self::appUrl(), 'https://');
    }

    public static function check(): Result
    {
        $url = self::appUrl();

        if (! str_starts_with($url, 'https://')) {
            return Result::ok(app()->isProduction() ? 'APP_URL is http; set it to the public https address if there is one' : 'APP_URL is http');
        }

        if (self::forced()) {
            return Result::ok('links are built from '.$url);
        }

        $proxies = trim((string) ($_ENV['TRUSTED_PROXIES'] ?? $_SERVER['TRUSTED_PROXIES'] ?? getenv('TRUSTED_PROXIES') ?: ''));

        return $proxies === ''
            ? Result::warn('APP_URL is https but foundation.url.force_app_url is off and TRUSTED_PROXIES is empty: behind a proxy, CSS and JS links come out as http:// and browsers block them')
            : Result::ok('links follow the proxy (TRUSTED_PROXIES='.$proxies.')');
    }

    private static function appUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }
}
