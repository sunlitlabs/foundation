<?php

namespace Sunlit\Foundation\Sms;

enum ConsentStatus: string
{
    /** Asked; waiting for the person to reply YES or tap the link. Nothing else is sent. */
    case Pending = 'pending';

    /** The person confirmed. Texts may be sent. */
    case Confirmed = 'confirmed';

    /** The person replied STOP or turned texts off. Nothing is sent until they opt in again. */
    case OptedOut = 'opted_out';
}
