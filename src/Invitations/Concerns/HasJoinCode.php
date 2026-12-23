<?php

namespace Sunlit\Foundation\Invitations\Concerns;

use Sunlit\Foundation\Invitations\JoinCode;

/**
 * For a tenant model with a join code: an `invite_code` string column (unique) and an
 * `invites_enabled` boolean. Override joinCodeColumn() / joinsEnabledColumn() for other names.
 */
trait HasJoinCode
{
    /** The tenant this code lets people into right now, or null (unknown, replaced or turned off). */
    public static function findByJoinCode(string $code): ?static
    {
        $model = new static;

        return static::query()
            ->where($model->joinCodeColumn(), JoinCode::normalize($code))
            ->where($model->joinsEnabledColumn(), true)
            ->first();
    }

    /** A code no tenant uses yet, for creating one. */
    public static function newJoinCode(): string
    {
        $column = (new static)->joinCodeColumn();

        return JoinCode::generate(fn (string $code) => static::query()->where($column, $code)->exists());
    }

    /** Replace the code, so old links and QR codes stop working. Returns the new code. */
    public function regenerateJoinCode(): string
    {
        $this->forceFill([$this->joinCodeColumn() => static::newJoinCode()])->save();

        return $this->getAttribute($this->joinCodeColumn());
    }

    public function joinsEnabled(): bool
    {
        return (bool) $this->getAttribute($this->joinsEnabledColumn());
    }

    /** Turn the code and its link on or off. The code itself stays the same. */
    public function setJoinsEnabled(bool $enabled): void
    {
        $this->forceFill([$this->joinsEnabledColumn() => $enabled])->save();
    }

    public function joinCodeColumn(): string
    {
        return 'invite_code';
    }

    public function joinsEnabledColumn(): string
    {
        return 'invites_enabled';
    }
}
