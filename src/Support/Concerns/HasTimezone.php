<?php

namespace Sunlit\Foundation\Support\Concerns;

use InvalidArgumentException;
use Sunlit\Foundation\Support\Timezone;

/**
 * For the User model, with the `timezone` column from the foundation-timezone-migrations tag.
 * null (or empty) means "use my browser's setting".
 */
trait HasTimezone
{
    /** A valid IANA id, or null when nothing (or something unusable) is saved. */
    public function timezone(): ?string
    {
        return Timezone::clean($this->attributes['timezone'] ?? null); // the stored value, without casts or accessors
    }

    /**
     * Without this accessor, `$user->timezone` on a model loaded without the column (just created
     * without one, or a partial select) is taken for a relation named timezone() and throws.
     */
    public function getTimezoneAttribute(?string $value): ?string
    {
        return $value;
    }

    /** Validates on set: anything but null, '' or an IANA id throws. */
    public function setTimezoneAttribute(?string $value): void
    {
        $value = $value === '' ? null : $value;

        if ($value !== null && ! Timezone::valid($value)) {
            throw new InvalidArgumentException("Unknown time zone [{$value}].");
        }

        $this->attributes['timezone'] = $value;
    }
}
