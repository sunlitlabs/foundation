<?php

namespace Sunlit\Foundation\Invitations;

/**
 * An invite opened by someone who still has to sign up or log in. It waits in the session
 * until they are signed in, when the app redeems it. Several kinds can wait at once, for
 * example a join code ("code") and a single-use invitation token ("token").
 */
final class PendingInvite
{
    private const PREFIX = 'foundation.pending_invite.';

    public static function remember(string $value, string $kind = 'code'): void
    {
        session()->put(self::PREFIX.$kind, $kind === 'code' ? JoinCode::normalize($value) : trim($value));
    }

    public static function get(string $kind = 'code'): ?string
    {
        $value = session(self::PREFIX.$kind);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Take it out of the session, so it is redeemed only once. */
    public static function pull(string $kind = 'code'): ?string
    {
        $value = session()->pull(self::PREFIX.$kind);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function forget(string $kind = 'code'): void
    {
        session()->forget(self::PREFIX.$kind);
    }
}
