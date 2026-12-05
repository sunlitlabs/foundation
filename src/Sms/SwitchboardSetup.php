<?php

namespace Sunlit\Foundation\Sms;

use Illuminate\Support\Facades\Route;
use Sunlit\Foundation\Doctor\Result;
use Sunlit\Foundation\Sms\Providers\SwitchboardProvider;

/**
 * What an app tells Switchboard about itself, and the checks that it is wired up. Everything a
 * person sees (the name that opens each text, what the texts are about, the terms and privacy
 * pages, the site HELP points to) comes from the app, never from Switchboard.
 */
final class SwitchboardSetup
{
    public static function enabled(): bool
    {
        return config('foundation.sms.driver') === 'switchboard';
    }

    public static function client(): SwitchboardClient
    {
        $provider = app(SmsManager::class)->provider('switchboard');

        return $provider instanceof SwitchboardProvider ? $provider->client() : new SwitchboardClient([]);
    }

    /**
     * How this app is presented, from its own settings: program and purpose from foundation.sms,
     * the site from foundation.sms.contact (or APP_URL), and the pages foundation.legal serves.
     *
     * @return array<string, string|null>
     */
    public static function branding(): array
    {
        $sms = app(Sms::class);
        $contact = (string) config('foundation.sms.contact');

        return [
            'program_name' => $sms->program(),
            'purpose' => $sms->purpose(),
            'site_url' => filter_var($contact, FILTER_VALIDATE_URL) ? $contact : rtrim((string) config('app.url'), '/'),
            'terms_url' => Route::has('foundation.sms-terms') ? route('foundation.sms-terms') : null,
            'privacy_url' => Route::has('foundation.privacy') ? route('foundation.privacy') : null,
        ];
    }

    /**
     * What this app shares about a person who agreed to texts: their name, and their email only
     * when foundation.sms.switchboard.contact_fields lists it. A person model can shape it with
     * a smsContact() method returning ['name' => ..., 'email' => ...].
     *
     * @return array<string, string>
     */
    public static function contactFor(SmsConsent $consent): array
    {
        $owner = $consent->owner;
        $fields = (array) config('foundation.sms.switchboard.contact_fields', ['name']);

        $contact = $owner && method_exists($owner, 'smsContact')
            ? (array) $owner->smsContact()
            : ['name' => $owner?->getAttribute('name'), 'email' => $owner?->getAttribute('email')];

        return array_filter(
            array_intersect_key($contact, array_flip($fields)),
            fn ($value) => is_string($value) && trim($value) !== '',
        );
    }

    /**
     * Compare this app's people with what Switchboard says, to catch a YES or STOP whose webhook was
     * lost (Switchboard retries a few times, then gives up). Someone who opted out is opted out here
     * too; someone Switchboard says this app has agreed is confirmed here. A person this app has as
     * confirmed but Switchboard does not is only reported: it never takes consent away.
     *
     * @return array{checked: int, confirmed: int, opted_out: int, unreachable: int, attention: list<string>}
     */
    public static function reconcile(): array
    {
        $client = self::client();
        $sms = app(Sms::class);
        $result = ['checked' => 0, 'confirmed' => 0, 'opted_out' => 0, 'unreachable' => 0, 'attention' => []];

        SmsConsent::query()
            ->whereIn('status', [ConsentStatus::Pending, ConsentStatus::Confirmed])
            ->each(function (SmsConsent $consent) use ($client, $sms, &$result): void {
                $status = $client->consentStatus($consent->phone);

                if ($status === null) {
                    $result['unreachable']++;

                    return;
                }

                $result['checked']++;
                $remote = (string) ($status['status'] ?? 'none');

                if ($remote === 'opted_out') {
                    $sms->optOut($consent, 'sms');
                    $result['opted_out']++;
                } elseif ($remote === 'agreed' && ($status['asked_by_you'] ?? false) && $consent->isPending()) {
                    $sms->confirm($consent, (string) (($status['via'] ?? null) ?: 'sms'), sendWelcome: false);
                    $result['confirmed']++;
                } elseif ($remote !== 'agreed' && $consent->isConfirmed()) {
                    $result['attention'][] = PhoneNumber::mask($consent->phone);
                }
            });

        return $result;
    }

    /** Where Switchboard should post replies and consent changes (the app's callback URL). */
    public static function callbackUrl(): ?string
    {
        return Route::has('foundation.sms.inbound') ? route('foundation.sms.inbound') : null;
    }

    public static function doctor(): Result
    {
        if (! self::enabled()) {
            return Result::ok('not used');
        }

        $config = (array) config('foundation.sms.switchboard', []);

        if (blank($config['url'] ?? null) || blank($config['token'] ?? null)) {
            return Result::fail('SMS_DRIVER is switchboard but SWITCHBOARD_URL or SWITCHBOARD_TOKEN is empty.');
        }

        if (self::callbackUrl() === null) {
            return Result::fail("Replies and consent changes cannot arrive: set 'sms' => ['routes' => true] in config/foundation.php.");
        }

        // A page waiting on this must not hang: a few seconds is enough to know it is unreachable.
        $profile = (new SwitchboardClient(array_replace($config, ['timeout' => 4])))->profile();
        if ($profile === null) {
            return Result::fail('Switchboard did not answer, or refused this app\'s token.');
        }

        if (blank($config['callback_secret'] ?? null)) {
            return Result::warn('Connected as '.($profile['slug'] ?? 'this app').', but SWITCHBOARD_CALLBACK_SECRET is empty, so replies and YES/STOP changes will be refused.');
        }

        return Result::ok('connected as '.($profile['slug'] ?? 'this app').'; callback '.self::callbackUrl());
    }
}
