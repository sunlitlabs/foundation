<?php

namespace Sunlit\Foundation\Notifications;

use Illuminate\Support\Collection;

/**
 * Marks a person's notifications read once they have opened what they are about: a notification's
 * url() is compared with the page being opened. MarkOpenedNotifications does this for page visits;
 * call mark() yourself when something is opened without one (a Livewire modal, an API or MCP tool).
 */
final class Opened
{
    /** How many of the newest unread notifications are compared. */
    private const LIMIT = 200;

    /** Returns how many were marked read. */
    public static function mark(object $user, string $url): int
    {
        $unread = self::matching($user, $url);
        $unread->each->markAsRead();

        return $unread->count();
    }

    /**
     * The unread notifications whose url is this page. The path must be the same, and every query
     * parameter the notification's url has must be in the opened one (more are fine: ?page=2).
     * A #fragment is ignored.
     */
    public static function matching(object $user, string $url): Collection
    {
        $opened = self::parts($url);

        if ($opened === null || ! method_exists($user, 'unreadNotifications')) {
            return collect();
        }

        return $user->unreadNotifications()->limit(self::LIMIT)->get()->filter(function ($notification) use ($opened) {
            $about = self::parts((string) ($notification->data['url'] ?? ''));

            return $about !== null
                && $about['path'] === $opened['path']
                && ($about['host'] === null || $opened['host'] === null || $about['host'] === $opened['host'])
                && collect($about['query'])->every(fn ($value, $key) => ($opened['query'][$key] ?? null) === $value);
        })->values();
    }

    /** @return array{host: ?string, path: string, query: array<array-key, mixed>}|null */
    private static function parts(string $url): ?array
    {
        $parts = $url === '' ? false : parse_url($url);

        if ($parts === false) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);

        return [
            'host' => isset($parts['host']) ? strtolower($parts['host']) : null,
            'path' => '/'.trim($parts['path'] ?? '', '/'),
            'query' => $query,
        ];
    }
}
