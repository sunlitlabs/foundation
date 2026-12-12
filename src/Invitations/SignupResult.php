<?php

namespace Sunlit\Foundation\Invitations;

use Illuminate\Database\Eloquent\Model;

/** What `Signup::register()` did. */
final class SignupResult
{
    public function __construct(
        /** The new account. */
        public readonly Model $user,
        /** False when an admin has to approve it before it can sign in (they are not signed in). */
        public readonly bool $approved,
        /** Where to send them: what they were invited into, or the app's home. */
        public readonly string $url,
    ) {}
}
