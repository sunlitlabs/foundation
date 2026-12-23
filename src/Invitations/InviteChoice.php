<?php

namespace Sunlit\Foundation\Invitations;

use LogicException;

/**
 * One extra thing to pick when inviting someone, such as their role. Return these from
 * `InviteRules::choices()`. The picked value is kept on the invitation as `$invitation->data[$name]`.
 */
final class InviteChoice
{
    /** Keys of an invitation's data that mean something to foundation itself. */
    private const RESERVED = ['guest', 'required', 'password', 'chosen', 'guest_at'];

    /**
     * @param  array<int|string, string>  $options  value => label; list only what this inviter may give
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly array $options,
        public readonly int|string|null $default = null,
        public readonly bool $required = true,
    ) {
        if (in_array($name, self::RESERVED, true)) {
            throw new LogicException("An invite choice cannot be called \"{$name}\": foundation uses that name.");
        }
    }

    public function offers(string $value): bool
    {
        return array_key_exists($value, $this->options);
    }
}
