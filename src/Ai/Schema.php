<?php

namespace Sunlit\Foundation\Ai;

use InvalidArgumentException;

/**
 * The JSON Schema subset an app may ask a reply to match, the same for every provider. It
 * rewrites the schema into the strict form providers accept, and checks the reply against the
 * app's own schema (including the limits providers do not enforce).
 *
 * Supported: type (a name or a list), properties, required, items, enum, const, anyOf,
 * description, format, minimum, maximum, minLength, maxLength, minItems, maxItems.
 * The top level is an object. An optional property the model leaves as null is dropped.
 */
final class Schema
{
    private const KEYWORDS = ['type', 'properties', 'required', 'items', 'enum', 'const', 'anyOf', 'description', 'title', 'format', 'additionalProperties', 'minimum', 'maximum', 'minLength', 'maxLength', 'minItems', 'maxItems'];

    private const TYPES = ['object', 'array', 'string', 'integer', 'number', 'boolean', 'null'];

    /** @param  array<string, mixed>  $schema */
    public static function assertSupported(array $schema): void
    {
        if (($schema['type'] ?? null) !== 'object') {
            throw new InvalidArgumentException('An AI reply schema must be an object at the top level.');
        }

        self::check($schema);
    }

    /**
     * What is sent: every property required, optional ones nullable, no extra properties, and
     * the limits some providers reject moved into the description.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public static function strict(array $schema): array
    {
        $out = array_intersect_key($schema, array_flip(['type', 'enum', 'const', 'description', 'format']));

        $limits = array_intersect_key($schema, array_flip(['minimum', 'maximum', 'minLength', 'maxLength', 'minItems', 'maxItems']));
        if ($limits !== []) {
            $note = implode(', ', array_map(fn ($k, $v) => "$k $v", array_keys($limits), $limits));
            $out['description'] = trim(($out['description'] ?? '')." ($note)");
        }

        if (isset($schema['anyOf'])) {
            $out['anyOf'] = array_map(self::strict(...), array_values($schema['anyOf']));
        }

        if (isset($schema['items'])) {
            $out['items'] = self::strict($schema['items']);
        }

        if (in_array('object', (array) ($schema['type'] ?? []), true)) {
            $required = (array) ($schema['required'] ?? []);
            $properties = [];

            foreach ((array) ($schema['properties'] ?? []) as $name => $property) {
                $strict = self::strict($property);
                $properties[$name] = in_array($name, $required, true) || self::allowsNull($property)
                    ? $strict
                    : ['anyOf' => [$strict, ['type' => 'null']]];
            }

            $out['properties'] = $properties === [] ? (object) [] : $properties;
            $out['required'] = array_map('strval', array_keys($properties));
            $out['additionalProperties'] = false;
        }

        return $out;
    }

    /**
     * Drop the nulls standing in for optional properties, then check. Returns the cleaned value
     * and the first thing wrong with it, if anything.
     *
     * @param  array<string, mixed>  $schema
     * @return array{0: mixed, 1: string|null}
     */
    public static function match(mixed $value, array $schema, string $path = 'reply'): array
    {
        if (isset($schema['anyOf'])) {
            foreach ($schema['anyOf'] as $option) {
                [$clean, $error] = self::match($value, $option, $path);
                if ($error === null) {
                    return [$clean, null];
                }
            }

            return [$value, "$path matches none of the allowed shapes"];
        }

        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            if (! array_filter($types, fn ($type) => self::is($value, $type))) {
                return [$value, "$path is not ".implode(' or ', $types)];
            }
        }

        if (array_key_exists('const', $schema) && $value !== $schema['const']) {
            return [$value, "$path is not the expected value"];
        }

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return [$value, "$path is not one of the allowed values"];
        }

        if (is_string($value)) {
            $length = mb_strlen($value);
            if ($length < ($schema['minLength'] ?? 0) || $length > ($schema['maxLength'] ?? PHP_INT_MAX)) {
                return [$value, "$path has the wrong length"];
            }
        }

        if (is_int($value) || is_float($value)) {
            if ((isset($schema['minimum']) && $value < $schema['minimum']) || (isset($schema['maximum']) && $value > $schema['maximum'])) {
                return [$value, "$path is out of range"];
            }
        }

        if (! is_array($value)) {
            return [$value, null];
        }

        $types = (array) ($schema['type'] ?? []);

        // An empty JSON object and an empty list both decode to [].
        if (in_array('array', $types, true) && array_is_list($value)) {
            if (count($value) < ($schema['minItems'] ?? 0) || count($value) > ($schema['maxItems'] ?? PHP_INT_MAX)) {
                return [$value, "$path has the wrong number of items"];
            }

            foreach ($value as $i => $item) {
                [$value[$i], $error] = self::match($item, $schema['items'] ?? [], "{$path}[$i]");
                if ($error !== null) {
                    return [$value, $error];
                }
            }

            return [$value, null];
        }

        if (! in_array('object', $types, true)) {
            return [$value, null];
        }

        $properties = (array) ($schema['properties'] ?? []);
        $required = (array) ($schema['required'] ?? []);

        foreach ($value as $name => $item) {
            if (! array_key_exists($name, $properties)) {
                return [$value, "$path has an unexpected property $name"];
            }

            if ($item === null && ! in_array($name, $required, true) && ! self::allowsNull($properties[$name])) {
                unset($value[$name]);

                continue;
            }

            [$value[$name], $error] = self::match($item, $properties[$name], "$path.$name");
            if ($error !== null) {
                return [$value, $error];
            }
        }

        foreach ($required as $name) {
            if (! array_key_exists($name, $value)) {
                return [$value, "$path is missing $name"];
            }
        }

        return [$value, null];
    }

    /** @param  array<string, mixed>  $schema */
    private static function check(array $schema): void
    {
        if ($unknown = array_diff(array_keys($schema), self::KEYWORDS)) {
            throw new InvalidArgumentException('AI reply schemas do not support: '.implode(', ', $unknown).'.');
        }

        if (! isset($schema['type']) && ! isset($schema['anyOf']) && ! isset($schema['enum']) && ! array_key_exists('const', $schema)) {
            throw new InvalidArgumentException('Every part of an AI reply schema needs a type, anyOf, enum or const.');
        }

        if (array_diff((array) ($schema['type'] ?? []), self::TYPES)) {
            throw new InvalidArgumentException('Unknown type in an AI reply schema.');
        }

        if (($schema['additionalProperties'] ?? false) !== false) {
            throw new InvalidArgumentException('AI reply schemas list every property: additionalProperties must be false.');
        }

        if (in_array('array', (array) ($schema['type'] ?? []), true) && ! isset($schema['items'])) {
            throw new InvalidArgumentException('An array in an AI reply schema needs items.');
        }

        if (in_array('object', (array) ($schema['type'] ?? []), true) && empty($schema['properties'])) {
            throw new InvalidArgumentException('An object in an AI reply schema needs properties.');
        }

        foreach (array_merge(array_values((array) ($schema['properties'] ?? [])), array_values((array) ($schema['anyOf'] ?? [])), isset($schema['items']) ? [$schema['items']] : []) as $child) {
            self::check($child);
        }
    }

    /** @param  array<string, mixed>  $schema */
    private static function allowsNull(array $schema): bool
    {
        if (isset($schema['anyOf'])) {
            return (bool) array_filter($schema['anyOf'], self::allowsNull(...));
        }

        return in_array('null', (array) ($schema['type'] ?? []), true);
    }

    private static function is(mixed $value, string $type): bool
    {
        return match ($type) {
            'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
            'array' => is_array($value) && array_is_list($value),
            'string' => is_string($value),
            'integer' => is_int($value) || (is_float($value) && floor($value) === $value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'null' => $value === null,
            default => false,
        };
    }
}
