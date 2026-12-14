<?php

namespace Sunlit\Foundation\Mcp;

use Sunlit\Foundation\Settings\SettingsStore;

/**
 * The three MCP switches, set on Admin → AI access and kept in the settings table. Nothing here
 * comes from the environment: `foundation.mcp.defaults` only says where a fresh install starts.
 */
final class McpSettings
{
    /** Personal access: people use the app's own features through an agent, as themselves. */
    public const PERSONAL = 'personal';

    /** System access: running the whole site through an agent. System admins only. */
    public const SYSTEM = 'system';

    /** Sign-in (OAuth 2.1), so Claude and ChatGPT can connect without a pasted token. */
    public const OAUTH = 'oauth';

    public static function on(string $switch): bool
    {
        $stored = app(SettingsStore::class)->get(self::key($switch));

        return filter_var($stored ?? self::default($switch), FILTER_VALIDATE_BOOL);
    }

    public static function set(string $switch, bool $on): void
    {
        app(SettingsStore::class)->set(self::key($switch), $on);
    }

    public static function default(string $switch): bool
    {
        // An app config from before these switches said "'access' => 'users'" for personal access.
        if ($switch === self::PERSONAL && config('foundation.mcp.access') === 'users') {
            return true;
        }

        return (bool) config("foundation.mcp.defaults.{$switch}", false);
    }

    private static function key(string $switch): string
    {
        return "foundation.mcp.{$switch}";
    }
}
