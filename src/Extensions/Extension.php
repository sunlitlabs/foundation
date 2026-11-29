<?php

namespace Sunlit\Foundation\Extensions;

use Sunlit\Foundation\Tenancy\PermissionRegistry;

/**
 * Base class for an extension (a module or plugin): installed once, enabled per tenant.
 *
 * Override only what the extension needs. Apps usually add their own abstract base on top
 * (App\Modules\Module, App\Plugins\Plugin) for app-specific pieces such as dashboard widgets
 * or ruleset support. To run per-tenant setup when it is enabled, add a public
 * enabled($tenant) method; the manager calls it after each enable.
 */
abstract class Extension
{
    abstract public function key(): string;

    abstract public function name(): string;

    public function description(): string
    {
        return '';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    /**
     * @return list<string> keys of extensions that must be enabled before this one
     */
    public function dependencies(): array
    {
        return [];
    }

    /**
     * Register this extension's permissions. Called once when it is installed. They only
     * apply in tenants that have it enabled, and are granted to system roles by default
     * the first time it is enabled.
     */
    public function permissions(PermissionRegistry $registry): void {}

    /**
     * @return list<SettingDefinition> settings each tenant can configure
     */
    public function settings(): array
    {
        return [];
    }

    /**
     * Run once when installed, for setup that is not permissions or hooks,
     * such as adding relationships to core models.
     */
    public function boot(): void {}

    /**
     * Register routes. Use the web, auth and verified middleware, and gate access with
     * the extension's permissions, which are never held while it is disabled.
     */
    public function routes(): void {}

    /**
     * Attach to filter and action hooks. Called once when installed; the hooks only run
     * for tenants that have the extension enabled.
     */
    public function hooks(ExtensionHooks $hooks): void {}
}
