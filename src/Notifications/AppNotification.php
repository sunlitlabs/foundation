<?php

namespace Sunlit\Foundation\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Base for an app's in-app + push notifications.
 *
 * Every notification is stored for the in-app list (the database channel). It is also
 * pushed to the user's devices when they have push on and at least one subscribed device.
 * A user who switched off a kind receives nothing of that kind. Add more channels by
 * overriding channels(), for example SmsChannel for people who want texts.
 *
 * The notifiable uses HasNotificationPreferences and
 * NotificationChannels\WebPush\HasPushSubscriptions (laravel-notification-channels/webpush).
 */
abstract class AppNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** The preference key a user can switch off. */
    abstract public function kind(): string;

    abstract public function title(): string;

    abstract public function body(): string;

    abstract public function url(): string;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (method_exists($notifiable, 'wantsNotification') && ! $notifiable->wantsNotification($this->kind())) {
            return [];
        }

        return $this->channels($notifiable);
    }

    /**
     * The channels for someone who has not switched this kind off.
     *
     * @return list<string>
     */
    protected function channels(object $notifiable): array
    {
        $channels = ['database'];

        if ($this->canPush($notifiable)) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    protected function canPush(object $notifiable): bool
    {
        return class_exists(WebPushChannel::class)
            && (! method_exists($notifiable, 'wantsPush') || $notifiable->wantsPush())
            && method_exists($notifiable, 'pushSubscriptions')
            && $notifiable->pushSubscriptions()->exists();
    }

    /**
     * @return array{kind: string, title: string, body: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind(),
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->url(),
        ];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title())
            ->body($this->body())
            ->icon((string) config('foundation.push.icon', '/icon.svg'))
            ->tag($this->kind())
            ->data(['url' => $this->url()]);
    }
}
