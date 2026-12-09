<?php

namespace Sunlit\Foundation\Registration\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * For a User model whose accounts can wait for an admin (a nullable `approved_at` column).
 * Admins are always approved. Foundation's People page, `Admins::grant()` and the first-run
 * page already set the column; an app's sign-up and login only ask `isApproved()`.
 *
 * Pair it with `HasAdminFlag` (or any model with an `isAdmin()` method) and cast
 * `approved_at` to `datetime`; this trait adds the cast for you when the model has none.
 */
trait HasApproval
{
    public function initializeHasApproval(): void
    {
        if (! isset($this->casts['approved_at'])) {
            $this->casts['approved_at'] = 'datetime';
        }
    }

    /** Admins are always approved; everyone else once an admin (or open sign-up) let them in. */
    public function isApproved(): bool
    {
        if (method_exists($this, 'isAdmin') && $this->isAdmin()) {
            return true;
        }

        return $this->getAttribute('approved_at') !== null;
    }

    /** Let this account in (keeps the date of an earlier approval). */
    public function approve(): static
    {
        $this->forceFill(['approved_at' => $this->getAttribute('approved_at') ?? now()])->save();

        return $this;
    }

    /** @param Builder<static> $query */
    public function scopeApproved(Builder $query): void
    {
        $query->whereNotNull($this->qualifyColumn('approved_at'));
    }

    /** Accounts still waiting for an admin. @param Builder<static> $query */
    public function scopePendingApproval(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('approved_at'));
    }
}
