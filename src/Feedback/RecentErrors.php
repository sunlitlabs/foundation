<?php

namespace Sunlit\Foundation\Feedback;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Keeps the last few server errors from this person's session for half an hour, so a problem report
 * made right after a crash can say what crashed, without asking them to describe an error page.
 * Only what the team needs is kept: the kind of error, a short message, where, and which page.
 */
final class RecentErrors
{
    private const KEEP = 3;

    private const MINUTES = 30;

    /** Start listening. Called once at boot when feedback is on. */
    public static function listen(ExceptionHandler $handler): void
    {
        if (method_exists($handler, 'reportable')) {
            $handler->reportable(function (Throwable $e): void {
                self::remember($e);
            });
        }
    }

    public static function remember(Throwable $e): void
    {
        $key = self::key();

        if ($key === null || self::ordinary($e)) {
            return;
        }

        $errors = Cache::get($key, []);
        $errors[] = [
            'id' => (string) Str::ulid(),
            'error' => class_basename($e),
            'message' => Diagnostics::text($e->getMessage(), 200),
            'where' => basename($e->getFile()).':'.$e->getLine(),
            'page' => Diagnostics::url('/'.ltrim(request()->path(), '/')),
            'method' => request()->method(),
            'at' => \Sunlit\Foundation\Support\Utc::iso(now()),
        ];

        Cache::put($key, array_slice($errors, -self::KEEP), now()->addMinutes(self::MINUTES));
    }

    /** @return list<array<string, mixed>> */
    public static function forSession(): array
    {
        $key = self::key();

        return $key === null ? [] : array_values((array) Cache::get($key, []));
    }

    private static function key(): ?string
    {
        try {
            if (! app()->bound('request') || ! request()->hasSession()) {
                return null;
            }

            $id = request()->session()->getId();
        } catch (Throwable) {
            return null;
        }

        return $id ? 'foundation.feedback.errors.'.$id : null;
    }

    /** Things that are expected in normal use: not an error worth reporting. */
    private static function ordinary(Throwable $e): bool
    {
        return $e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof AuthorizationException
            || $e instanceof TokenMismatchException
            || $e instanceof ModelNotFoundException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500);
    }
}