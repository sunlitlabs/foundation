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

    /** @var list<array{label: string, target: string, description: ?string}> */
    private array $links = [];

    /**
     * @param  Closure(object): bool  $resolver
     */
    public function resolveUsing(?Closure $resolver): void
    {
        $this->resolver = $resolver;
    }

    /** Whether a custom rule decides admins (then the column cannot be toggled from the UI). */
    public function hasResolver(): bool
    {
        return $this->resolver !== null;
    }

    /**
     * Add a link to the system admin page (the app's own admin screens: site settings,
     * modules, ...). $target is a route name or a URL.
     */
    public function link(string $label, string $target, ?string $description = null): void
    {
        $this->links[] = ['label' => $label, 'target' => $target, 'description' => $description];
    }

    /** @return list<array{label: string, url: string, description: ?string}> */
    public function links(): array
    {
        return array_map(fn (array $l) => [
            'label' => $l['label'],
            'url' => \Illuminate\Support\Facades\Route::has($l['target']) ? route($l['target']) : url($l['target']),
            'description' => $l['description'],
        ], $this->links);
    }

    /** The user model class (foundation.admin.user_model, else the "users" auth provider's). */
    public function model(): string
    {
        return (string) (config('foundation.admin.user_model') ?: config('auth.providers.users.model'));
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
