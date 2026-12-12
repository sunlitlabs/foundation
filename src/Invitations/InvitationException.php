<?php

namespace Sunlit\Foundation\Invitations;

use RuntimeException;

/** An invitation that cannot be made or used. The message is a plain sentence, safe to show. */
class InvitationException extends RuntimeException
{
    public static function notAllowed(): self
    {
        return new self(__('You cannot invite people here.'));
    }

    public static function noneLeft(): self
    {
        return new self(__('You have used all of your invitations.'));
    }

    public static function unusable(): self
    {
        return new self(__('That invitation is not valid any more.'));
    }

    public static function wrongEmail(): self
    {
        return new self(__('This invitation was sent to a different email address.'));
    }

    public static function closed(): self
    {
        return new self(__('New accounts are not being accepted right now.'));
    }
}
