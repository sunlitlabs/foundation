<?php

namespace Sunlit\Foundation\Extensions;

use InvalidArgumentException;
use UnitEnum;

/**
 * A per-scope setting declared by an extension. $scope says who may change it; apps use
 * their own enum or string (for example "admin" for technical settings, "manage" for
 * settings that shape how the group is run).
 */
readonly class SettingDefinition
{
    /**
     * @param  array<string, string>  $options  value => label, for select settings
     */
    public function __construct(
        public string $key,
        public string $label,
        public SettingType $type,
        public mixed $default,
        public UnitEnum|string $scope = 'manage',
        public array $options = [],
        public ?string $description = null,
    ) {}

    public static function boolean(string $key, string $label, bool $default = false, UnitEnum|string $scope = 'manage', ?string $description = null): static
    {
        return new static($key, $label, SettingType::Boolean, $default, $scope, description: $description);
    }

    public static function integer(string $key, string $label, int $default = 0, UnitEnum|string $scope = 'manage', ?string $description = null): static
    {
        return new static($key, $label, SettingType::Integer, $default, $scope, description: $description);
    }

    public static function text(string $key, string $label, string $default = '', UnitEnum|string $scope = 'manage', ?string $description = null): static
    {
        return new static($key, $label, SettingType::Text, $default, $scope, description: $description);
    }

    /**
     * @param  array<string, string>  $options  value => label
     */
    public static function select(string $key, string $label, array $options, string $default, UnitEnum|string $scope = 'manage', ?string $description = null): static
    {
        return new static($key, $label, SettingType::Select, $default, $scope, $options, $description);
    }

    /**
     * Coerce a submitted value to this setting's type, or throw if it is not valid.
     */
    public function cast(mixed $value): bool|int|string
    {
        return match ($this->type) {
            SettingType::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            SettingType::Integer => is_numeric($value) ? (int) $value : throw $this->invalid(),
            SettingType::Text => is_scalar($value) ? (string) $value : throw $this->invalid(),
            SettingType::Select => is_string($value) && array_key_exists($value, $this->options) ? $value : throw $this->invalid(),
        };
    }

    /** Override to throw the app's own exception type. */
    protected function invalid(): \Throwable
    {
        return new InvalidArgumentException("Invalid value for setting [{$this->key}].");
    }
}
