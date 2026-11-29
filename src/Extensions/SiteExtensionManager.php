<?php

namespace Sunlit\Foundation\Extensions;

use Sunlit\Foundation\Settings\SettingsStore;

/**
 * Extensions (modules, plugins) for single-site apps: installed once, enabled or disabled
 * for the whole install. The multi-tenant counterpart is ExtensionManager.
 *
 * State lives in the SettingsStore under "extensions.{key}" as
 * ['enabled' => bool, 'settings' => array], so no migration is needed beyond the settings
 * table. Hooks registered by an extension run for unscoped calls (scope null) while it is
 * enabled. Extension permissions() are not used: gate site extensions with the `admin`
 * gate or the app's own policies, and guard their routes with the `foundation.extension`
 * middleware (404 while disabled).
 *
 * Apps may subclass it (App\Modules\ModuleManager) and rebind SiteExtensionManager::class,
 * or use it as is. Seams: registering(), guardEnable(), afterEnabling(), changed(),
 * enabledByDefault().
 */
class SiteExtensionManager
{
    /** @var class-string<ExtensionException> */
    protected string $exception = ExtensionException::class;

    /** Prefix of the SettingsStore keys that hold each extension's state. */
    protected string $storePrefix = 'extensions.';

    /** @var array<string, Extension> */
    protected array $extensions = [];

    public function __construct(
        protected HookRegistry $hooks,
    ) {
        $this->hooks->resolveUnscopedUsing(fn (string $key): bool => $this->isEnabled($key));
    }

    /**
     * Install an extension: attach its routes and hooks.
     */
    public function register(Extension $extension): void
    {
        $key = $extension->key();

        if (isset($this->extensions[$key])) {
            throw $this->exception::duplicate($key);
        }

        $extension->boot();
        $extension->routes();
        $extension->hooks(new ExtensionHooks($this->hooks, $key));

        $this->registering($extension);

        $this->extensions[$key] = $extension;
    }

    /**
     * @return array<string, Extension>
     */
    public function all(): array
    {
        return $this->extensions;
    }

    public function has(string $key): bool
    {
        return isset($this->extensions[$key]);
    }

    public function find(string $key): Extension
    {
        return $this->extensions[$key] ?? throw $this->exception::unknown($key);
    }

    public function isEnabled(string $key): bool
    {
        if (! isset($this->extensions[$key])) {
            return false;
        }

        $state = $this->state($key);

        return (bool) ($state['enabled'] ?? $this->enabledByDefault($this->extensions[$key]));
    }

    /**
     * @return array<string, Extension> the enabled extensions
     */
    public function enabled(): array
    {
        return array_filter($this->extensions, fn (Extension $extension): bool => $this->isEnabled($extension->key()));
    }

    public function enable(string $key): void
    {
        $extension = $this->find($key);

        $this->guardEnable($extension);

        foreach ($extension->dependencies() as $dependency) {
            if (! $this->isEnabled($dependency)) {
                throw $this->exception::missingDependency($key, $dependency);
            }
        }

        $this->store()->set($this->storeKey($key), [...$this->state($key), 'enabled' => true]);

        $this->changed();
        $this->afterEnabling($extension);
    }

    public function disable(string $key): void
    {
        $this->find($key);

        foreach ($this->enabled() as $other) {
            if (in_array($key, $other->dependencies(), true)) {
                throw $this->exception::requiredBy($key, $other->key());
            }
        }

        $this->store()->set($this->storeKey($key), [...$this->state($key), 'enabled' => false]);

        $this->changed();
    }

    /**
     * @return array<string, mixed> every setting of the extension, with defaults filled in
     */
    public function settings(string $key): array
    {
        $stored = $this->state($key)['settings'] ?? [];
        $values = [];

        foreach ($this->find($key)->settings() as $definition) {
            $values[$definition->key] = $stored[$definition->key] ?? $definition->default;
        }

        return $values;
    }

    public function setting(string $key, string $name): mixed
    {
        $settings = $this->settings($key);

        return array_key_exists($name, $settings) ? $settings[$name] : throw $this->exception::unknownSetting($name);
    }

    /**
     * Change settings. Every value is checked before any is saved. Authorise the caller
     * first (usually the `admin` gate); scopes on the definitions are not checked here.
     *
     * @param  array<string, mixed>  $values
     */
    public function updateSettings(string $key, array $values): void
    {
        $definitions = collect($this->find($key)->settings())->keyBy('key');

        if (! $this->isEnabled($key)) {
            throw $this->exception::notEnabled($key);
        }

        $changes = [];
        foreach ($values as $name => $value) {
            $definition = $definitions->get($name) ?? throw $this->exception::unknownSetting($name);
            $changes[$name] = $definition->cast($value);
        }

        $state = $this->state($key);
        $this->store()->set($this->storeKey($key), [...$state, 'settings' => [...($state['settings'] ?? []), ...$changes]]);

        $this->changed();
    }

    // ---- Seams for the app's subclass -----------------------------------------------------

    /** Called while installing, after hooks; register drivers, widgets and so on. */
    protected function registering(Extension $extension): void {}

    /** Throw to refuse enabling. */
    protected function guardEnable(Extension $extension): void {}

    /** Runs after each enable. By default calls the extension's enabled(), if it has one. */
    protected function afterEnabling(Extension $extension): void
    {
        if (method_exists($extension, 'enabled')) {
            $extension->enabled();
        }
    }

    /** Runs after enable, disable and settings changes. */
    protected function changed(): void {}

    /**
     * Whether an extension nobody has switched on or off yet counts as enabled. New
     * capabilities are opt-in, so the default is false; return true for core pieces an
     * app ships as extensions but wants on from the start.
     */
    protected function enabledByDefault(Extension $extension): bool
    {
        return false;
    }

    /**
     * @return array{enabled?: bool, settings?: array<string, mixed>}
     */
    protected function state(string $key): array
    {
        $state = $this->store()->get($this->storeKey($key));

        return is_array($state) ? $state : [];
    }

    protected function storeKey(string $key): string
    {
        return $this->storePrefix.$key;
    }

    protected function store(): SettingsStore
    {
        return app(SettingsStore::class);
    }
}
