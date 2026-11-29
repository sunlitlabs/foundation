<?php

namespace Sunlit\Foundation\Sms\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Sunlit\Foundation\Sms\SmsConsent;

/**
 * A number was asked, confirmed, or opted out. Listen to keep app records in step (for example,
 * stop offering text notifications to someone who replied STOP).
 */
class SmsConsentChanged
{
    use Dispatchable;

    public function __construct(public SmsConsent $consent) {}
}
