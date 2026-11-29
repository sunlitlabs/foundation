<?php

namespace Sunlit\Foundation\Sms;

use Illuminate\Notifications\Notification;

/**
 * Notification channel for texts. The notification has toSms($notifiable): string; the
 * notifiable has routeNotificationForSms(): a phone number, or ['phone' => ..., 'gateway' => ...].
 * Numbers that have not confirmed are skipped by Sms::send().
 */
class SmsChannel
{
    public function __construct(private Sms $sms) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $route = $notifiable->routeNotificationFor('sms', $notification);
        $route = is_array($route) ? $route : ['phone' => $route];

        if (empty($route['phone']) || ! method_exists($notification, 'toSms')) {
            return;
        }

        $this->sms->send($route['phone'], $notification->toSms($notifiable), array_diff_key($route, ['phone' => true]));
    }
}
