<?php

namespace Sunlit\Foundation\Sms;

/**
 * How a consent request started. "Invited" means someone else added the number, so the
 * confirmation text explains who and why, and the person must say yes before anything else.
 */
enum ConsentSource: string
{
    case Registration = 'registration';
    case Profile = 'profile';
    case Invited = 'invited';
    case Keyword = 'keyword';
}
