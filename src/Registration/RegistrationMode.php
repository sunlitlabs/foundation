<?php

namespace Sunlit\Foundation\Registration;

/**
 * Who may create an account on an install. The first account can always register (it
 * becomes the admin), so an install is never locked out by its own mode.
 */
enum RegistrationMode: string
{
    /** Anyone can register. */
    case Open = 'open';

    /** Anyone can register; an admin approves the account before it can sign in. */
    case Approval = 'approval';

    /** Registering needs a valid invitation. */
    case InviteOnly = 'invite';

    /** Only an admin's invitation (or an admin adding them) makes an account. */
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open registration',
            self::Approval => 'Open, admin approves',
            self::InviteOnly => 'Invite only',
            self::Closed => 'Closed',
        };
    }

    /** One plain sentence for choosing a mode (the setup page, settings screens). */
    public function description(): string
    {
        return match ($this) {
            self::Open => 'Anyone who finds the site can make an account.',
            self::Approval => 'Anyone can ask for an account and an admin lets them in. Invited people go straight in.',
            self::InviteOnly => 'Only people with an invitation can make an account.',
            self::Closed => 'Nobody can sign up on their own. Only admins invite or add people.',
        };
    }

    /** The safe default for a public deployment: never open by accident. */
    public static function default(): self
    {
        return self::InviteOnly;
    }
}
