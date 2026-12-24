<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;
use Sunlit\Foundation\Support\Script;
use Sunlit\Foundation\Support\Stylesheet;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Puts the "Updating, reconnecting" script on every HTML page of the web group, so open pages
 * cope with a redeploy without the app changing its layouts. Added to the web group.
 */
class AddUpdatingNotice
{
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $response = $next($request);

        if (! config('foundation.updating.enabled') || ! $response instanceof Response
            || $response->headers->has('Content-Disposition')
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $html = (string) $response->getContent();
        $at = strripos($html, '</body>');

        if ($at === false || str_contains($html, 'id="foundation-updating-script"')) {
            return $response;
        }

        // setContent() would swap the view for the string, which tests and other middleware read.
        $original = $response->original;
        $response->setContent(substr($html, 0, $at).$this->tags($request).substr($html, $at));
        $response->original = $original;

        return $response;
    }

    private function tags(Request $request): string
    {
        $nonce = Vite::cspNonce();
        $nonce = $nonce ? ' nonce="'.e($nonce).'"' : '';
        $health = $request->getBaseUrl().'/'.ltrim((string) config('foundation.updating.health_path', '/up'), '/');

        return '<link rel="stylesheet" href="'.e(Stylesheet::url('updating')).'"'.$nonce.'>'
            .'<script id="foundation-updating-script" src="'.e(Script::url('updating')).'" data-navigate-once'
            .' data-health="'.e($health).'" data-message="'.e(__((string) config('foundation.updating.message'))).'"'.$nonce.'></script>';
    }
}
