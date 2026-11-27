<?php

namespace Sunlit\Foundation\Admin;

use Closure;

/**
 * Decides who is a site administrator. Backed by a boolean users column by default
 * (config foundation.admin.column); apps with another rule call resolveUsing().
 */
class Admins
{
    private ?Closure $resolver = null;

    /**
     * @param  Closure(object): bool  $resolver
     */
    public function resolveUsing(?Closure $resolver): void
    {
        $this->resolver = $resolver;
    }

    public function check(?object $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->resolver !== null) {
            return (bool) ($this->resolver)($user);
        }

        return (bool) ($user->{$this->column()} ?? false);
    }

    public function column(): string
    {
        return (string) config('foundation.admin.column', 'is_admin');
    }

    /**
     * Admins among the given model's users, using the column. Apps with a custom resolver
     * that also need queries should keep their own query (the resolver cannot be turned into SQL).
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    public function query(string $model): \Illuminate\Database\Eloquent\Builder
    {
        return $model::query()->where($this->column(), true);
    }

    /**
     * Whether removing admin rights from (or deleting) this user would leave no admin.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    public function isLast(object $user, string $model): bool
    {
        return $this->check($user) && $this->query($model)->count() <= 1;
    }
}
