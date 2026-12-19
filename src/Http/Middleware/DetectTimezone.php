<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunlit\Foundation\Support\Timezone;
use Symfony\Component\HttpFoundation\Response;

/** Reads the browser's `foundation_tz` cookie (rejecting anything that is not an IANA id) into Support\Timezone. */
class DetectTimezone
{
    public function handle(Request $request, Closure $next): Response
    {
        Timezone::begin($request->cookies->get(Timezone::COOKIE));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        Timezone::end();
    }
}
