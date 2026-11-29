<?php

namespace Sunlit\Foundation\Extensions;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Sunlit\Foundation\Tenancy\PermissionRegistry;
use UnitEnum;

/**
 * Knows which extensions are installed and which are enabled for each tenant.
 *
 * Apps subclass it (App\Modules\ModuleManager, App\Plugins\PluginManager), set the pivot
 * model and columns, and bind the subclass as a singleton. The pivot table holds one row
 * per tenant and extension: the tenant id, the extension key, `enabled` and `settings`
 * (JSON, nullable), with a unique index on tenant id + key.
 *
 * Seams for app-specific behaviour: registering(), guardEnable(), afterEnabling(),
 * changed(), grantDefaults(), allows() and settingPermission().
 */
abstract class ExtensionManager
{
    /** @var class-string<Model> the per-tenant pivot model */
    protected string $model;

    /** Column on the pivot table that holds the tenant id. */
    protected string $tenantColumn = 'tenant_id';

    /** Column on the pivot table that holds the extension key. */
    protected string $keyColumn = 'extension_key';

    /** @var class-string<ExtensionException> */
    protected string $exception = ExtensionException::class;

    /** @var array<string, Extension> */
    protected array $extensions = [];

    /** @var array<string, list<string>> permission keys each extension registered */
    protected array $permissionKeys = [];

    /** @var array<int|string, list<string>> enabled extension keys by tenant id */
    protected array $enabledCache = [];

    public function __construct(
        protected PermissionRegistry $permissions,
        protected HookRegistry $hooks,
    ) {
        $this->hooks->resolveEnabledUsing(fn (Model $tenant, string $key): bool => $this->isEnabled($tenant, $key));
    }

    /**
     * Install an extension: record its permissions and attach its hooks.
     */
    public function register(Extension $extension): void
    {
        $key = $extension->key();

        if (isset($this->extensions[$key])) {
            throw $this->exception::duplicate($key);
        }

        $before = array_keys($this->permissions->all());
        $extension->permissions($this->permissions);
        $this->permissionKeys[$key] = array_values(array_diff(array_keys($this->permissions->all()), $before));
        $this->permissions->assignToExtension($this->permissionKeys[$key], $key);

        $extension->boot();
        $extension->routes();
        $extension->hooks($this->hooksFor($key));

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

    /**
     * @return list<string> permission keys the extension registered
     */
    public function permissionsOf(string $key): array
    {
        return $this->permissionKeys[$key] ?? [];
    }

    public function isEnabled(Model $tenant, string $key): bool
    {
        return in_array($key, $this->enabledKeys($tenant), true);
    }

    /**
     * @return array<string, Extension> extensions enabled for the tenant
     */
    public function enabled(Model $tenant): array
    {
        return array_intersect_key($this->extensions, array_flip($this->enabledKeys($tenant)));
    }

    /**
     * Enable an extension. The first time, system roles receive its default permissions;
     * re-enabling leaves role permissions as the tenant's admins last set them.
     */
    public function enable(Model $tenant, string $key): void
    {
        $extension = $this->find($key);

        $this->guardEnable($tenant, $extension);

        foreach ($extension->dependencies() as $dependency) {
            if (! $this->isEnabled($tenant, $dependency)) {
                throw $this->exception::missingDependency($key, $dependency);
            }
        }

        DB::transaction(function () use ($tenant, $key): void {
            $record = $this->query($tenant, $key)->first()
                ?? new $this->model([$this->tenantColumn => $tenant->getKey(), $this->keyColumn => $key]);
            $isNew = ! $record->exists;

            $record->enabled = true;
            $record->save();

            if ($isNew) {
                $this->grantDefaults($tenant, $this->permissionsOf($key));
            }
        });

        $this->changed($tenant);
        $this->afterEnabling($tenant, $extension);
    }

    public function disable(Model $tenant, string $key): void
    {
        $this->find($key);

        foreach ($this->enabled($tenant) as $other) {
            if (in_array($key, $other->dependencies(), true)) {
                throw $this->exception::requiredBy($key, $other->key());
            }
        }

        $this->query($tenant, $key)->update(['enabled' => false]);

        $this->changed($tenant);
    }

    /**
     * @return array<string, mixed> every setting of the extension, with defaults filled in
     */
    public function settings(Model $tenant, string $key): array
    {
        $stored = $this->query($tenant, $key)->first()?->settings ?? [];
        $values = [];

        foreach ($this->find($key)->settings() as $definition) {
            $values[$definition->key] = $stored[$definition->key] ?? $definition->default;
        }

        return $values;
    }

    public function setting(Model $tenant, string $key, string $name): mixed
    {
        $settings = $this->settings($tenant, $key);

        return array_key_exists($name, $settings) ? $settings[$name] : throw $this->exception::unknownSetting($name);
    }

    /**
     * Change settings as a user. Every value is checked before any is saved, and each
     * setting needs the permission its scope calls for.
     *
     * @param  array<string, mixed>  $values
     */
    public function updateSettings(Model $tenant, string $key, array $values, mixed $actor): void
    {
        $definitions = collect($this->find($key)->settings())->keyBy('key');
        $record = $this->query($tenant, $key)->where('enabled', true)->first()
            ?? throw $this->exception::notEnabled($key);

        $changes = [];
        foreach ($values as $name => $value) {
            $definition = $definitions->get($name) ?? throw $this->exception::unknownSetting($name);

            if (! $this->allows($tenant, $actor, $this->settingPermission($definition))) {
                throw $this->exception::notAllowed($name);
            }

            $changes[$name] = $definition->cast($value);
        }

        $record->update(['settings' => [...($record->settings ?? []), ...$changes]]);

        $this->changed($tenant);
    }

    /**
     * Forget what is cached for the tenant. Called after enable, disable and settings changes.
     */
    public function flush(?Model $tenant = null): void
    {
        if ($tenant === null) {
            $this->enabledCache = [];
        } else {
            unset($this->enabledCache[$tenant->getKey()]);
        }
    }

    // ---- Seams for the app's subclass -----------------------------------------------------

    /** The hook slice an extension receives. Override to hand out an app subclass. */
    protected function hooksFor(string $key): ExtensionHooks
    {
        return new ExtensionHooks($this->hooks, $key);
    }

    /** Called while installing, after hooks; register widgets, map kinds, tools and so on. */
    protected function registering(Extension $extension): void {}

    /** Throw to refuse enabling (for example, the tenant's ruleset is unsupported). */
    protected function guardEnable(Model $tenant, Extension $extension): void {}

    /** Runs after each enable. By default calls the extension's enabled($tenant), if it has one. */
    protected function afterEnabling(Model $tenant, Extension $extension): void
    {
        if (method_exists($extension, 'enabled')) {
            $extension->enabled($tenant);
        }
    }

    /** Runs after enable, disable and settings changes. Call parent to clear the cache. */
    protected function changed(Model $tenant): void
    {
        $this->flush($tenant);
    }

    /**
     * Give the tenant's system roles the defaults among these permissions, the first time
     * an extension is enabled. Expects $tenant->roles() with `key`, `is_system` and an
     * array-cast `permissions` column; override when the app's roles differ.
     *
     * @param  list<string>  $permissionKeys
     */
    protected function grantDefaults(Model $tenant, array $permissionKeys): void
    {
        foreach ($tenant->roles()->where('is_system', true)->get() as $role) {
            $defaults = array_intersect($permissionKeys, $this->permissions->defaultsFor($role->key));

            $role->update([
                'permissions' => array_values(array_unique([...($role->permissions ?? []), ...$defaults])),
            ]);
        }
    }

    /** Whether the actor holds the permission in the tenant. Defaults to $tenant->allows(). */
    protected function allows(Model $tenant, mixed $actor, string $permission): bool
    {
        return $tenant->allows($actor, $permission);
    }

    /**
     * The permission needed to change a setting: the scope enum's permission() if it has
     * one, otherwise the scope's string or enum value.
     */
    protected function settingPermission(SettingDefinition $definition): string
    {
        $scope = $definition->scope;

        if (is_object($scope) && method_exists($scope, 'permission')) {
            return $scope->permission();
        }

        return match (true) {
            $scope instanceof BackedEnum => (string) $scope->value,
            $scope instanceof UnitEnum => $scope->name,
            default => $scope,
        };
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Model>
     */
    protected function query(Model $tenant, string $key)
    {
        return $this->model::query()
            ->where($this->tenantColumn, $tenant->getKey())
            ->where($this->keyColumn, $key);
    }

    /**
     * @return list<string>
     */
    protected function enabledKeys(Model $tenant): array
    {
        return $this->enabledCache[$tenant->getKey()] ??= $this->model::query()
            ->where($this->tenantColumn, $tenant->getKey())
            ->where('enabled', true)
            ->pluck($this->keyColumn)
            ->all();
    }
}
