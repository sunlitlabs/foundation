<?php

namespace Sunlit\Foundation\Extensions;

use RuntimeException;

/**
 * Errors from the ExtensionManager. Apps subclass it to keep their own exception type and
 * wording: override $noun ("Module") and $tenantNoun ("homestead").
 */
class ExtensionException extends RuntimeException
{
    protected static string $noun = 'Extension';

    protected static string $tenantNoun = 'tenant';

    public static function unknown(string $key): static
    {
        return new static(static::$noun." [{$key}] is not installed.");
    }

    public static function notEnabled(string $key): static
    {
        return new static(static::$noun." [{$key}] is not enabled for this ".static::$tenantNoun.'.');
    }

    public static function duplicate(string $key): static
    {
        return new static(static::$noun." [{$key}] is already registered.");
    }

    public static function missingDependency(string $key, string $dependency): static
    {
        return new static(static::$noun." [{$key}] needs [{$dependency}] to be enabled first.");
    }

    public static function requiredBy(string $key, string $dependent): static
    {
        return new static(static::$noun." [{$dependent}] needs [{$key}], so it cannot be disabled.");
    }

    public static function unknownSetting(string $key): static
    {
        return new static("Unknown setting [{$key}].");
    }

    public static function invalidSetting(string $key): static
    {
        return new static("Invalid value for setting [{$key}].");
    }

    public static function notAllowed(string $key): static
    {
        return new static("You are not allowed to change setting [{$key}].");
    }
}
