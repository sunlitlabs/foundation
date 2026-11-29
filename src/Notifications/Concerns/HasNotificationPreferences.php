<?php

namespace Sunlit\Foundation\Notifications\Concerns;

/**
 * Per-user switches for kinds of notification, stored in a JSON `notification_preferences`
 * column (cast it to array). Everything is on until the user turns it off. "push" is
 * the kind that turns web push on or off as a whole.
 *
 * List the kinds in a NOTIFICATION_KINDS constant on the model, or override
 * notificationKinds().
 */
trait HasNotificationPreferences
{
    /**
     * @return list<string>
     */
    public function notificationKinds(): array
    {
        return defined(static::class.'::NOTIFICATION_KINDS') ? static::NOTIFICATION_KINDS : ['push'];
    }

    public function wantsNotification(string $kind): bool
    {
        return (bool) (($this->notification_preferences ?? [])[$kind] ?? true);
    }

    public function wantsPush(): bool
    {
        return $this->wantsNotification('push');
    }

    /**
     * Save the switches for the known kinds; kinds left out keep their current value.
     *
     * @param  array<string, bool>  $preferences
     */
    public function setNotificationPreferences(array $preferences): void
    {
        $this->forceFill([
            'notification_preferences' => collect($this->notificationKinds())
                ->mapWithKeys(fn (string $kind) => [$kind => (bool) ($preferences[$kind] ?? $this->wantsNotification($kind))])
                ->all(),
        ])->save();
    }
}
