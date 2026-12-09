<?php

namespace Sunlit\Foundation\Registration;

use Sunlit\Foundation\Settings\SettingsStore;

/**
 * The install's name and who may sign up, read from and written to the SettingsStore under
 * the keys the first-run page already uses (`foundation.setup.site_name_key` and
 * `foundation.setup.registration.{key,modes,default}`), so the setup page, the Admin → Site
 * page and an app's own sign-up screen all agree. Bound as a singleton.
 *
 * ```php
 * $registration = app(Registration::class);
 * $registration->name();                  // "Printshop"
 * $registration->open();                  // may anyone create an account?
 * $registration->approvalRequired();      // an admin approves new accounts first
 * ```
 */
class Registration
{
    public function __construct(private readonly SettingsStore $settings) {}

    /** The site name an admin set, else `app.name`. */
    public function name(): string
    {
        $key = $this->nameKey();
        $stored = $key === null ? null : $this->settings->get($key);

        return filled($stored) ? (string) $stored : (string) config('app.name');
    }

    public function setName(string $name): void
    {
        if (($key = $this->nameKey()) !== null) {
            $this->settings->set($key, $name);
        }
    }

    /** Whether the install keeps a site name (`foundation.setup.site_name_key` is set). */
    public function managesName(): bool
    {
        return $this->nameKey() !== null;
    }

    /** Whether the install keeps a sign-up mode (`foundation.setup.registration.key` is set). */
    public function managesMode(): bool
    {
        return $this->modeKey() !== null;
    }

    /**
     * The modes this app offers (`foundation.setup.registration.modes`, all of them when null).
     *
     * @return list<RegistrationMode>
     */
    public function offered(): array
    {
        $offered = config('foundation.setup.registration.modes');

        return $offered === null
            ? RegistrationMode::cases()
            : array_values(array_filter(array_map(fn ($m) => $m instanceof RegistrationMode ? $m : RegistrationMode::tryFrom((string) $m), (array) $offered)));
    }

    /**
     * The mode in force. A stored mode this app does not offer, or none at all, falls back
     * to the configured default (`foundation.setup.registration.default`, else invite only),
     * so a fresh install is never open by accident.
     */
    public function mode(): RegistrationMode
    {
        $key = $this->modeKey();
        $stored = $key === null ? null : RegistrationMode::tryFrom((string) $this->settings->get($key));

        return $stored !== null && in_array($stored, $this->offered(), true) ? $stored : $this->default();
    }

    /** The mode a fresh install starts in. */
    public function default(): RegistrationMode
    {
        $offered = $this->offered();
        $configured = config('foundation.setup.registration.default');
        $configured = $configured instanceof RegistrationMode ? $configured : RegistrationMode::tryFrom((string) $configured);

        if ($configured !== null && in_array($configured, $offered, true)) {
            return $configured;
        }

        return in_array(RegistrationMode::default(), $offered, true) || $offered === []
            ? RegistrationMode::default()
            : $offered[0];
    }

    public function setMode(RegistrationMode $mode): void
    {
        if (($key = $this->modeKey()) !== null) {
            $this->settings->set($key, $mode->value);
        }
    }

    /** Whether anyone may create an account on their own (open, or open with approval). */
    public function open(): bool
    {
        return in_array($this->mode(), [RegistrationMode::Open, RegistrationMode::Approval], true);
    }

    /** Whether a new account waits for an admin before it can sign in. */
    public function approvalRequired(): bool
    {
        return $this->mode() === RegistrationMode::Approval;
    }

    private function nameKey(): ?string
    {
        $key = config('foundation.setup.site_name_key');

        return $key ? (string) $key : null;
    }

    private function modeKey(): ?string
    {
        $key = config('foundation.setup.registration.key');

        return $key ? (string) $key : null;
    }
}
