<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunlit\Foundation\Extensions\SiteExtensionManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * `foundation.extension:{key}`: answers 404 while a site extension is disabled, so its
 * routes look like they do not exist. Single-site apps only (SiteExtensionManager).
 */
class EnsureExtensionEnabled
{
    public function __construct(private SiteExtensionManager $extensions) {}

    public function handle(Request $request, Closure $next, string $key): Response
    {
        abort_unless($this->extensions->isEnabled($key), 404);

        return $next($request);
    }
}
