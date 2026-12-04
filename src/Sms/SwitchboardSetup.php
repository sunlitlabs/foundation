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

        $profile = self::client()->profile();
        if ($profile === null) {
            return Result::fail('Switchboard did not answer, or refused this app\'s token.');
        }

        if (blank($config['callback_secret'] ?? null)) {
            return Result::warn('Connected as '.($profile['slug'] ?? 'this app').', but SWITCHBOARD_CALLBACK_SECRET is empty, so replies and YES/STOP changes will be refused.');
        }

        return Result::ok('connected as '.($profile['slug'] ?? 'this app').'; callback '.self::callbackUrl());
    }
}
