<?php

namespace Sunlit\Foundation\Settings;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Keys and connections an admin sets on System → Setup instead of in the environment: Switchboard,
 * Twilio, web push keys. Each field maps to a config path; a saved value wins over the environment
 * and an empty one falls back to it, so a deploy that sets env vars keeps working. Secrets are
 * stored encrypted and never shown again. Apps add their own with SystemSetup::group().
 *
 * Needs the SettingsStore table (foundation.settings); without it the page says so.
 */
final class SystemSetup
{
    private const PREFIX = 'setup.';

    /** @var array<string, array{label: string, description: string, fields: array<string, array<string, mixed>>, when: callable|null}> */
    private static array $groups = [];

    /** @var array<string, mixed> config values as the environment gave them, before saved ones were laid over */
    private static array $environment = [];

    /** @var array<string, true> config paths currently holding a saved value */
    private static array $overlaid = [];

    /**
     * @param  array<string, array{label: string, config: string, secret?: bool, type?: string, options?: array<string, string>, help?: string, placeholder?: string}>  $fields  keyed by field name
     * @param  callable|null  $when  shows the group only when it returns true
     */
    public static function group(string $key, string $label, string $description, array $fields, ?callable $when = null): void
    {
        self::$groups[$key] = compact('label', 'description', 'fields', 'when');
    }

    /** @return array<string, array{label: string, description: string, fields: array<string, array<string, mixed>>, when: callable|null}> */
    public static function groups(): array
    {
        return array_filter(self::$groups, fn ($group) => $group['when'] === null || ($group['when'])());
    }

    public static function available(): bool
    {
        try {
            return Schema::hasTable((string) config('foundation.settings.table', 'settings'));
        } catch (Throwable) {
            return false;
        }
    }

    /** Lay saved values over config. Cheap: the store reads once per process. */
    public static function apply(): void
    {
        if (! config('foundation.admin.setup_page', true)) {
            return;
        }

        $store = app(SettingsStore::class);

        foreach (self::$groups as $groupKey => $group) {
            foreach ($group['fields'] as $name => $field) {
                self::$environment[$field['config']] ??= config($field['config']);

                $stored = $store->get(self::PREFIX.$groupKey.'.'.$name);

                if (is_string($stored) && $stored !== '') {
                    config([$field['config'] => self::open($stored, (bool) ($field['secret'] ?? false))]);
                    self::$overlaid[$field['config']] = true;
                } elseif (isset(self::$overlaid[$field['config']])) {
                    // Something saved earlier was cleared: the environment's value applies again.
                    config([$field['config'] => self::$environment[$field['config']]]);
                    unset(self::$overlaid[$field['config']]);
                }
            }
        }
    }

    /**
     * Where each field's value comes from, for the page: 'saved', 'environment' or null. The value
     * itself is returned only for fields that are not secret.
     *
     * @return array<string, array{source: string|null, value: string|null}>
     */
    public static function state(string $groupKey): array
    {
        $store = app(SettingsStore::class);
        $state = [];

        foreach (self::$groups[$groupKey]['fields'] ?? [] as $name => $field) {
            $secret = (bool) ($field['secret'] ?? false);
            $stored = $store->get(self::PREFIX.$groupKey.'.'.$name);
            $saved = is_string($stored) && $stored !== '';
            $env = self::$environment[$field['config']] ?? config($field['config']);

            $state[$name] = [
                'source' => $saved ? 'saved' : (filled($env) ? 'environment' : null),
                'value' => $secret ? null : ($saved ? self::open($stored, false) : (filled($env) ? (string) $env : null)),
            ];
        }

        return $state;
    }

    /**
     * Save one group. A blank plain field goes back to the environment's value; a blank secret
     * keeps what is saved.
     *
     * @param  array<string, mixed>  $input
     */
    public static function save(string $groupKey, array $input): void
    {
        $store = app(SettingsStore::class);

        foreach (self::$groups[$groupKey]['fields'] ?? [] as $name => $field) {
            $value = trim((string) ($input[$name] ?? ''));
            $key = self::PREFIX.$groupKey.'.'.$name;

            if ($value === '') {
                if (! ($field['secret'] ?? false)) {
                    $store->forget($key);
                }

                continue;
            }

            $store->set($key, ($field['secret'] ?? false) ? 'enc:'.Crypt::encryptString($value) : $value);
        }
    }

    /** Forget everything saved for a group, so the environment's values apply again. */
    public static function clear(string $groupKey): void
    {
        $store = app(SettingsStore::class);

        foreach (array_keys(self::$groups[$groupKey]['fields'] ?? []) as $name) {
            $store->forget(self::PREFIX.$groupKey.'.'.$name);
        }
    }

    /** @return array<string, string> validation rules for one group's fields */
    public static function rules(string $groupKey): array
    {
        $rules = [];

        foreach (self::$groups[$groupKey]['fields'] ?? [] as $name => $field) {
            $rules[$name] = match (true) {
                ($field['type'] ?? 'text') === 'select' => ['nullable', 'in:'.implode(',', array_keys($field['options'] ?? []))],
                ($field['type'] ?? 'text') === 'url' => ['nullable', 'url', 'max:500'],
                default => ['nullable', 'string', 'max:500'],
            };
        }

        return $rules;
    }

    /** The built-in groups. Called by the service provider. */
    public static function registerDefaults(): void
    {
        // A fresh boot (and a fresh test app) starts from the environment's values again.
        self::$environment = [];
        self::$overlaid = [];

        $sms = fn () => (bool) config('foundation.sms.routes') || filled(config('foundation.sms.driver'));

        self::group('texting', __('Text messages'), __('How this app sends texts. Leave it on the default to follow the environment.'), [
            'driver' => ['label' => __('Send texts through'), 'config' => 'foundation.sms.driver', 'type' => 'select', 'options' => [
                '' => __('Default (from the environment)'), 'switchboard' => 'Switchboard', 'twilio' => 'Twilio', 'log' => __('Log only (nothing is sent)'),
            ]],
        ], $sms);

        self::group('switchboard', 'Switchboard', __('The shared texting service. Copy these from this app\'s page in Switchboard.'), [
            'url' => ['label' => __('Switchboard address'), 'config' => 'foundation.sms.switchboard.url', 'type' => 'url', 'placeholder' => 'https://switchboard.example.test'],
            'token' => ['label' => __('This app\'s token'), 'config' => 'foundation.sms.switchboard.token', 'secret' => true],
            'callback_secret' => ['label' => __('Callback secret'), 'config' => 'foundation.sms.switchboard.callback_secret', 'secret' => true, 'help' => __('Switchboard signs the replies it sends this app with it.')],
        ], $sms);

        self::group('twilio', 'Twilio', __('Only if this app texts through its own Twilio account instead of Switchboard.'), [
            'sid' => ['label' => 'Account SID', 'config' => 'foundation.sms.twilio.sid'],
            'token' => ['label' => 'Auth token', 'config' => 'foundation.sms.twilio.token', 'secret' => true],
            'messaging_service_sid' => ['label' => 'Messaging Service SID', 'config' => 'foundation.sms.twilio.messaging_service_sid'],
            'from' => ['label' => __('From number'), 'config' => 'foundation.sms.twilio.from'],
        ], fn () => (bool) config('foundation.sms.routes') && config('foundation.sms.driver') !== 'switchboard');

        self::group('push', __('Push notifications'), __('The keys that let this app send notifications to phones and browsers.'), [
            'public_key' => ['label' => __('Public key'), 'config' => 'webpush.vapid.public_key'],
            'private_key' => ['label' => __('Private key'), 'config' => 'webpush.vapid.private_key', 'secret' => true],
        ], fn () => (bool) config('foundation.push.routes'));
    }

    /** Forget registered groups and remembered environment values (tests). */
    public static function flush(): void
    {
        self::$groups = [];
        self::$environment = [];
        self::$overlaid = [];
    }

    private static function open(string $stored, bool $secret): string
    {
        if (! str_starts_with($stored, 'enc:')) {
            return $stored;
        }

        try {
            return Crypt::decryptString(substr($stored, 4));
        } catch (DecryptException) {
            return ''; // the app key changed: treat as not set
        }
    }
}
