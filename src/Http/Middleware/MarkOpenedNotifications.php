<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunlit\Foundation\Notifications\Opened;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opening the page a notification is about marks it read. Added to the web group.
 *
 * They are marked before the page is built, so the bell on it already counts them as read, and
 * put back if the page turns out not to open (a redirect, 403, 404 or error).
 */
class MarkOpenedNotifications
{
    public function handle(Request $request, Closure $next): Response
    {
        $marked = $this->shouldCheck($request)
            ? rescue(function () use ($request) {
                $found = Opened::matching($request->user(), $request->fullUrl());
                $found->each->markAsRead();

                return $found;
            }, collect())
            : collect();

        $response = $next($request);

        if (! $response->isSuccessful()) {
            rescue(fn () => $marked->each->markAsUnread());
        }

        return $response;
    }

    /** A person looking at a page: not a form post, a background request or a browser prefetch. */
    private function shouldCheck(Request $request): bool
    {
        $purpose = $request->headers->get('Sec-Purpose', $request->headers->get('Purpose', $request->headers->get('X-Moz', '')));

        return config('foundation.notifications.read_on_open')
            && $request->isMethod('GET')
            && ! $request->expectsJson()
            && $request->acceptsHtml()
            && ! str_contains((string) $purpose, 'prefetch')
            && $request->user() !== null
            // The inbox lists them; it is not what they are about.
            && ! $request->routeIs('foundation.notifications');
    }
}
