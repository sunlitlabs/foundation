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

    /** @var list<array{label: string, target: string, description: ?string, ability: string}> */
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
     * Add a link to the Admin page (the app's own admin screens: site settings, modules, ...).
     * $target is a route name or a URL. $ability is what a role needs to see the link (the app's
     * admin screens by default; "tickets.view" for a screen that Support should reach).
     */
    public function link(string $label, string $target, ?string $description = null, string $ability = 'admin'): void
    {
        $this->links[] = ['label' => $label, 'target' => $target, 'description' => $description, 'ability' => $ability];
    }

    /**
     * The links the signed-in admin may use.
     *
     * @return list<array{label: string, url: string, description: ?string}>
     */
    public function links(): array
    {
        $roles = app(AdminRoles::class);
        $user = auth()->user();

        return array_values(array_map(fn (array $l) => [
            'label' => $l['label'],
            'url' => \Illuminate\Support\Facades\Route::has($l['target']) ? route($l['target']) : url($l['target']),
            'description' => $l['description'],
        ], array_filter($this->links, fn (array $l) => $user === null || $roles->can($user, $l['ability']))));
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
     * Make an account a system admin. Apps that approve accounts also approve it, so a new
     * admin can always sign in. Use this rather than setting the column yourself.
     *
     * @throws CannotChangeAdmin when the app decides admins with its own rule
     */
    public function grant(\Illuminate\Database\Eloquent\Model $user): void
    {
        $this->ensureToggleable();

        $user->forceFill([$this->column() => true]);

        if ($this->hasApproval($user)) {
            $user->forceFill(['approved_at' => $user->getAttribute('approved_at') ?? now()]);
        }

        $user->save();
    }

    /**
     * Remove system admin. Never removes the last admin, and never your own rights ($actor),
     * so an install can't lock itself out from the web.
     *
     * @throws CannotChangeAdmin
     */
    public function revoke(\Illuminate\Database\Eloquent\Model $user, ?object $actor = null): void
    {
        $this->ensureToggleable();

        if (! $this->check($user)) {
            return;
        }

        if ($actor instanceof \Illuminate\Database\Eloquent\Model && $user->is($actor)) {
            throw new CannotChangeAdmin(__('You cannot remove your own system admin rights. Ask another admin, or use php artisan foundation:admin.'));
        }

        if ($this->isLast($user, $user::class)) {
            throw new CannotChangeAdmin(__('There must always be at least one system admin.'));
        }

        $user->forceFill([$this->column() => false])->save();
    }

    /** Whether the users table has approved_at (accounts wait for an admin before signing in). */
    public function hasApproval(\Illuminate\Database\Eloquent\Model $user): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn($user->getTable(), 'approved_at');
    }

    private function ensureToggleable(): void
    {
        if ($this->hasResolver()) {
            throw new CannotChangeAdmin(__('This app decides who is a system admin with its own rule, so it is managed elsewhere.'));
        }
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
