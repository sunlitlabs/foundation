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
        $own = defined(static::class.'::NOTIFICATION_KINDS') ? static::NOTIFICATION_KINDS : ['push'];

        // Kinds that foundation features add (feedback), for the people they apply to.
        return array_values(array_unique(array_merge($own, app(\Sunlit\Foundation\Notifications\NotificationKinds::class)->forUser($this))));
    }

    /**
     * The words beside a kind's switch on the notification page. Override notificationKindLabels()
     * with ['kind' => 'Label'] for the app's own; anything left out is made from the key.
     *
     * @return array<string, string>
     */
    public function notificationKindLabels(): array
    {
        return [];
    }

    public function notificationKindLabel(string $kind): string
    {
        return $this->notificationKindLabels()[$kind]
            ?? ($kind === 'push' ? __('Push notifications on my devices') : (app(\Sunlit\Foundation\Notifications\NotificationKinds::class)->label($kind) ?? \Illuminate\Support\Str::headline($kind)));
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
