<?php

namespace Sunlit\Foundation\Setup;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Sunlit\Foundation\Admin\Admins;
use Throwable;

/**
 * First-run state. "Complete" is monotonic: once true it is cached forever and never
 * goes back, while "not complete" is never cached (a request racing ahead of setup, such
 * as a health check, must not wedge the app in a setup redirect loop).
 */
class SetupState
{
    private bool $complete = false;

    private ?Closure $resolver = null;

    public function __construct(private Admins $admins) {}

    /**
     * @param  Closure(): bool  $resolver
     */
    public function completeUsing(?Closure $resolver): void
    {
        $this->resolver = $resolver;
        $this->complete = false;
    }

    public function isComplete(): bool
    {
        if ($this->complete) {
            return true;
        }

        $key = $this->cacheKey();

        try {
            if ($key !== null && Cache::get($key)) {
                return $this->complete = true;
            }
        } catch (Throwable) {
            // Cache table missing (not migrated yet): fall through to the real check.
        }

        try {
            $done = $this->resolver !== null ? (bool) ($this->resolver)() : $this->anAdminExists();
        } catch (Throwable) {
            return false; // tables not migrated yet
        }

        if ($done) {
            $this->markComplete();
        }

        return $done;
    }

    public function markComplete(): void
    {
        $this->complete = true;

        try {
            if (($key = $this->cacheKey()) !== null) {
                Cache::forever($key, true);
            }
        } catch (Throwable) {
            // Best effort: the in-process flag still holds.
        }
    }

    /** Forget the remembered state (tests, or after wiping the database). */
    public function reset(): void
    {
        $this->complete = false;

        try {
            if (($key = $this->cacheKey()) !== null) {
                Cache::forget($key);
            }
        } catch (Throwable) {
        }
    }

    /** Whether this app tracks setup at all: a custom rule, or a users table with the admin column. */
    public function isTracked(): bool
    {
        try {
            return $this->resolver !== null || Schema::hasColumn('users', $this->admins->column());
        } catch (Throwable) {
            return false;
        }
    }

    private function anAdminExists(): bool
    {
        return DB::table('users')->where($this->admins->column(), true)->exists();
    }

    private function cacheKey(): ?string
    {
        $key = config('foundation.setup.cache_key', 'foundation.setup.complete');

        return $key ? (string) $key : null;
    }
}
