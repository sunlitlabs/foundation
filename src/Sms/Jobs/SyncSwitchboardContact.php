<?php

namespace Sunlit\Foundation\Sms\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Sunlit\Foundation\Sms\SmsConsent;
use Sunlit\Foundation\Sms\SwitchboardSetup;

/**
 * Tells Switchboard who a phone number belongs to, so its inbox shows a name instead of a bare
 * number. One way only: the app sends, Switchboard never sends contacts back. Only people who
 * agreed to texts are shared, and they are removed again when they opt out.
 *
 * It looks at the person's consent when it runs, not when it was queued, so a late job never
 * shares someone who has since said STOP.
 */
class SyncSwitchboardContact implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function __construct(public string $phone, public bool $forget = false) {}

    public function handle(): void
    {
        if (! SwitchboardSetup::enabled()) {
            return;
        }

        $consent = SmsConsent::forPhone($this->phone);
        $client = SwitchboardSetup::client();

        if ($this->forget || ! $consent?->isConfirmed()) {
            $client->forgetContact($this->phone);

            return;
        }

        $contact = SwitchboardSetup::contactFor($consent);

        if ($contact !== []) {
            $client->syncContact($this->phone, $contact);
        }
    }
}
