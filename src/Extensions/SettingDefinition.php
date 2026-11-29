<?php

namespace Sunlit\Foundation\Extensions;

use InvalidArgumentException;
use UnitEnum;

/**
 * A per-scope setting declared by an extension. $scope says who may change it; apps use
 * their own enum or string (for example "admin" for technical settings, "manage" for
 * settings that shape how the group is run).
 *
 * Apps subclass it to set their own default scope and exception:
 *
 *     final readonly class SettingDefinition extends \Sunlit\Foundation\Extensions\SettingDefinition
 *     {
 *         protected static function defaultScope(): SettingScope { return SettingScope::Manage; }
 *     }
 */
readonly class SettingDefinition
{
    public UnitEnum|string $scope;

    /**
     * @param  array<string, string>  $options  value => label, for select settings
     * @param  ?string  $section  heading the setting is listed under, when a page groups them
     * @param  UnitEnum|string|null  $scope  null means defaultScope()
     */
    public function __construct(
        public string $key,
        public string $label,
        public SettingType $type,
        public mixed $default,
        UnitEnum|string|null $scope = null,
        public array $options = [],
        public ?string $description = null,
        public ?string $section = null,
    ) {
        $this->scope = $scope ?? static::defaultScope();
    }

    /** The scope used when none is given. Override in the app's subclass. */
    protected static function defaultScope(): UnitEnum|string
    {
        return 'manage';
    }

    public static function boolean(string $key, string $label, bool $default = false, UnitEnum|string|null $scope = null, ?string $description = null, ?string $section = null): static
    {
        return new static($key, $label, SettingType::Boolean, $default, $scope, description: $description, section: $section);
    }

    public static function integer(string $key, string $label, int $default = 0, UnitEnum|string|null $scope = null, ?string $description = null, ?string $section = null): static
    {
        return new static($key, $label, SettingType::Integer, $default, $scope, description: $description, section: $section);
    }

    public static function text(string $key, string $label, string $default = '', UnitEnum|string|null $scope = null, ?string $description = null, ?string $section = null): static
    {
        return new static($key, $label, SettingType::Text, $default, $scope, description: $description, section: $section);
    }

    /**
     * @param  array<string, string>  $options  value => label
     */
    public static function select(string $key, string $label, array $options, string $default, UnitEnum|string|null $scope = null, ?string $description = null, ?string $section = null): static
    {
        return new static($key, $label, SettingType::Select, $default, $scope, $options, $description, $section);
    }

    /**
     * A list of the tenant's members, stored as user ids.
     */
    public static function members(string $key, string $label, UnitEnum|string|null $scope = null, ?string $description = null, ?string $section = null): static
    {
        return new static($key, $label, SettingType::Members, [], $scope, description: $description, section: $section);
    }

    /**
     * Coerce a submitted value to this setting's type, or throw if it is not valid.
     *
     * @return bool|int|string|list<int>
     */
    public function cast(mixed $value): bool|int|string|array
    {
        return match ($this->type) {
            SettingType::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            SettingType::Integer => is_numeric($value) ? (int) $value : throw $this->invalid(),
            SettingType::Text => is_scalar($value) ? (string) $value : throw $this->invalid(),
            SettingType::Select => is_string($value) && array_key_exists($value, $this->options) ? $value : throw $this->invalid(),
            SettingType::Members => is_array($value) && collect($value)->every(fn ($id) => is_numeric($id))
                ? collect($value)->map(fn ($id) => (int) $id)->unique()->values()->all()
                : throw $this->invalid(),
        };
    }

    /** Override to throw the app's own exception type. */
    protected function invalid(): \Throwable
    {
        return new InvalidArgumentException("Invalid value for setting [{$this->key}].");
    }
}
