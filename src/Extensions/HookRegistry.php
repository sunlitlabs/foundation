<?php

namespace Sunlit\Foundation\Extensions;

use Closure;

/**
 * Filter and action hooks that extensions (modules, plugins) use to extend an app.
 *
 * Extensions are enabled per scope (a homestead, a campaign, a team). A listener
 * registered for an extension only runs for scopes where that extension is enabled,
 * so an extension can never affect a scope that has not opted in. Listeners
 * registered without an extension key (core code) always run.
 *
 * Apps bind one instance as a singleton and give it an enabled-resolver.
 */
class HookRegistry
{
    /** @var array<string, array<int, list<array{callback: callable, extension: ?string}>>> */
    private array $listeners = [];

    private ?Closure $enabledResolver = null;

    private ?Closure $unscopedResolver = null;

    /**
     * @param  Closure(object, string): bool  $resolver  (scope, extension key) => enabled?
     */
    public function resolveEnabledUsing(Closure $resolver): void
    {
        $this->enabledResolver = $resolver;
    }

    /**
     * For single-site apps: decide whether an extension's listeners run when a hook is
     * called without a scope. Without this resolver they never do.
     *
     * @param  Closure(string): bool  $resolver  (extension key) => enabled?
     */
    public function resolveUnscopedUsing(Closure $resolver): void
    {
        $this->unscopedResolver = $resolver;
    }

    public function listen(string $hook, callable $callback, int $priority = 10, ?string $extension = null): void
    {
        $this->listeners[$hook][$priority][] = ['callback' => $callback, 'extension' => $extension];
    }

    /**
     * Pass a value through every listener of a hook. Each listener receives
     * ($value, $scope, ...$args) and returns the new value.
     */
    public function filter(string $hook, mixed $value, ?object $scope = null, mixed ...$args): mixed
    {
        foreach ($this->listenersFor($hook, $scope) as $callback) {
            $value = $callback($value, $scope, ...$args);
        }

        return $value;
    }

    /**
     * Notify every listener of a hook. Each listener receives ($scope, ...$args).
     */
    public function action(string $hook, ?object $scope = null, mixed ...$args): void
    {
        foreach ($this->listenersFor($hook, $scope) as $callback) {
            $callback($scope, ...$args);
        }
    }

    public function hasListeners(string $hook): bool
    {
        return ! empty($this->listeners[$hook]);
    }

    /**
     * @return list<callable>
     */
    private function listenersFor(string $hook, ?object $scope): array
    {
        $byPriority = $this->listeners[$hook] ?? [];
        ksort($byPriority);

        $callbacks = [];
        foreach ($byPriority as $listeners) {
            foreach ($listeners as $listener) {
                if ($this->shouldRun($listener['extension'], $scope)) {
                    $callbacks[] = $listener['callback'];
                }
            }
        }

        return $callbacks;
    }

    private function shouldRun(?string $extension, ?object $scope): bool
    {
        if ($extension === null) {
            return true;
        }

        if ($scope === null) {
            return $this->unscopedResolver !== null && ($this->unscopedResolver)($extension);
        }

        if ($this->enabledResolver === null) {
            return false;
        }

        return ($this->enabledResolver)($scope, $extension);
    }
}
