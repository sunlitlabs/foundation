<?php

namespace Sunlit\Foundation\Sms\Contracts;

use Sunlit\Foundation\Sms\SmsConsent;

/**
 * A provider that keeps its own record of who agreed to texts (Switchboard, which owns the number
 * but not the app's people). The app is told when someone confirms on its own page, before the
 * welcome text goes out through the provider.
 */
interface TracksConsent
{
    /**
     * @param  string  $via  how they agreed: "link" or "web" (a YES text reaches the provider first, so it is not passed back)
     */
    public function consentConfirmed(SmsConsent $consent, string $via): void;

    /**
     * The person turned texts off in the app (not by texting STOP, which the provider already knows).
     *
     * @param  string  $via  how: "web" or the app's own word for it
     */
    public function consentRevoked(SmsConsent $consent, string $via): void;
}
