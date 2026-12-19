<?php

namespace Sunlit\Foundation\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Auth;

/**
 * "What zone is this viewer in?" One answer for display (storage stays UTC):
 * the signed-in user's saved zone, else the zone the browser reported (cookie
 * `foundation_tz`, checked by DetectTimezone), else UTC. Outside a web request
 * (console, queues, mail) it is always UTC.
 */
class Timezone
{
    public const COOKIE = 'foundation_tz';

    /** The browser-reported zone for the request in flight; null outside one or when unknown. */
    private static ?string $detected = null;

    private static bool $inRequest = false;

    public static function valid(mixed $zone): bool
    {
        return is_string($zone) && $zone !== '' && in_array($zone, self::identifiers(), true);
    }

    /** A valid IANA id, or null. */
    public static function clean(mixed $zone): ?string
    {
        return self::valid($zone) ? $zone : null;
    }

    /** @return list<string> */
    public static function identifiers(): array
    {
        static $all = null;

        return $all ??= DateTimeZone::listIdentifiers();
    }

    /** The web middleware starts and ends a request; the cookie value is validated here. */
    public static function begin(mixed $cookie): void
    {
        self::$inRequest = true;
        self::$detected = self::clean($cookie);
    }

    public static function end(): void
    {
        self::$inRequest = false;
        self::$detected = null;
    }

    public static function detected(): ?string
    {
        return self::$inRequest ? self::$detected : null;
    }

    /** The signed-in user's saved zone, or null (not signed in, nothing saved, or not valid). */
    public static function saved(): ?string
    {
        if (! self::$inRequest) {
            return null;
        }

        $user = Auth::user();

        return $user !== null && method_exists($user, 'timezone') ? self::clean($user->timezone()) : null;
    }

    public static function current(): string
    {
        return self::saved() ?? self::detected() ?? 'UTC';
    }

    /** How the zone in effect was chosen: "saved", "browser" or "default". */
    public static function source(): string
    {
        return self::saved() !== null ? 'saved' : (self::detected() !== null ? 'browser' : 'default');
    }

    /** "UTC+01:00" for a zone right now. */
    public static function offset(string $zone): string
    {
        $offset = CarbonImmutable::now($zone)->format('P');

        return $offset === '+00:00' ? 'UTC' : 'UTC'.$offset;
    }

    /**
     * Zones grouped by region for a select, "UTC" excluded (it is its own choice).
     *
     * @return array<string, list<string>>
     */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::identifiers() as $id) {
            if ($id === 'UTC' || ! str_contains($id, '/')) {
                continue;
            }
            $groups[strstr($id, '/', true)][] = $id;
        }

        return $groups;
    }

    /** A time in the viewer's zone, for display. */
    public static function show(\DateTimeInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->setTimezone(self::current());
    }
}
