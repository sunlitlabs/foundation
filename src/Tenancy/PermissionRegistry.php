<?php

namespace Sunlit\Foundation\Tenancy;

use InvalidArgumentException;

/**
 * Central catalogue of permissions and role templates.
 *
 * Core code and extensions register here. A permission lists the role templates that
 * receive it by default; tenant admins can change role permissions per tenant later.
 */
class PermissionRegistry
{
    /** @var array<string, array{label: string, group: string, description: ?string, defaults: list<string>}> */
    private array $permissions = [];

    /** @var array<string, array{name: string, join_default: bool}> */
    private array $roleTemplates = [];

    /** @var array<string, string> permission key => extension key */
    private array $extensionOwners = [];

    /**
     * @param  list<string>  $defaultRoles  role template keys granted this permission by default
     */
    public function register(
        string $key,
        string $label,
        string $group = 'General',
        array $defaultRoles = [],
        ?string $description = null,
    ): void {
        if (isset($this->permissions[$key])) {
            throw new InvalidArgumentException("Permission [{$key}] is already registered.");
        }

        $this->permissions[$key] = [
            'label' => $label,
            'group' => $group,
            'description' => $description,
            'defaults' => array_values($defaultRoles),
        ];
    }

    /**
     * Mark permissions as belonging to an extension, so they only apply where it is enabled.
     *
     * @param  list<string>  $keys
     */
    public function assignToExtension(array $keys, string $extension): void
    {
        foreach ($keys as $key) {
            $this->extensionOwners[$key] = $extension;
        }
    }

    public function extensionOf(string $key): ?string
    {
        return $this->extensionOwners[$key] ?? null;
    }

    /**
     * Defaults for a role template, leaving out extension permissions. Those are granted
     * when the extension is enabled for a tenant.
     *
     * @return list<string>
     */
    public function coreDefaultsFor(string $roleKey): array
    {
        return array_values(array_filter(
            $this->defaultsFor($roleKey),
            fn (string $key) => $this->extensionOf($key) === null,
        ));
    }

    public function registerRoleTemplate(string $key, string $name, bool $joinDefault = false): void
    {
        $this->roleTemplates[$key] = ['name' => $name, 'join_default' => $joinDefault];
    }

    public function has(string $key): bool
    {
        return isset($this->permissions[$key]);
    }

    /** @return array<string, array{label: string, group: string, description: ?string, defaults: list<string>}> */
    public function all(): array
    {
        return $this->permissions;
    }

    /** @return array<string, array<string, array{label: string, group: string, description: ?string, defaults: list<string>}>> */
    public function grouped(): array
    {
        $groups = [];
        foreach ($this->permissions as $key => $permission) {
            $groups[$permission['group']][$key] = $permission;
        }

        return $groups;
    }

    /** @return array<string, array{name: string, join_default: bool}> */
    public function roleTemplates(): array
    {
        return $this->roleTemplates;
    }

    /** @return list<string> permission keys a role template receives by default */
    public function defaultsFor(string $roleKey): array
    {
        return array_keys(array_filter(
            $this->permissions,
            fn (array $permission) => in_array($roleKey, $permission['defaults'], true),
        ));
    }

    /**
     * @param  list<string>  $keys
     * @return list<string> only the keys that are registered
     */
    public function onlyKnown(array $keys): array
    {
        return array_values(array_filter($keys, fn (string $key) => $this->has($key)));
    }
}
