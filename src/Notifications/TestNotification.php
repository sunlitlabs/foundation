<?php

namespace Sunlit\Foundation\Notifications;

/**
 * "Send me a test": proves the whole path (queue, in-app list, push to this device) works.
 */
final class TestNotification extends AppNotification
{
    public function kind(): string
    {
        return 'test';
    }

    public function title(): string
    {
        return __('Test notification');
    }

    public function body(): string
    {
        return __('If you can read this, notifications work on this device.');
    }

    public function url(): string
    {
        return route('foundation.notifications', [], false);
    }
}
