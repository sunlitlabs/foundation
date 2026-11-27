<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers from config foundation.headers. A response that already
 * carries a header (a route with its own stricter CSP) keeps it. Alias: "foundation.headers".
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'Content-Security-Policy' => config('foundation.headers.csp'),
            'X-Frame-Options' => config('foundation.headers.frame_options', 'DENY'),
            'Referrer-Policy' => config('foundation.headers.referrer_policy', 'same-origin'),
            'X-Content-Type-Options' => config('foundation.headers.content_type_options', 'nosniff'),
        ];

        foreach ($headers as $name => $value) {
            if ($value && ! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
