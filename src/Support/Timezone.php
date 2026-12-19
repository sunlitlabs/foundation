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

    /** Depth of utc() calls in flight; above zero, current() is UTC. */
    private static int $forcedUtc = 0;

    /**
     * Run a callback with current() forced to UTC: render a mailable or notification
     * for someone else, or any job that runs inline (sync queue) inside a web request.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function utc(callable $callback): mixed
    {
        self::$forcedUtc++;
        try {
            return $callback();
        } finally {
            self::$forcedUtc--;
        }
    }

    /** Legacy names browsers still report, and the canonical id each maps to. */
    private const ALIASES = [
        'Asia/Calcutta' => 'Asia/Kolkata', 'Asia/Saigon' => 'Asia/Ho_Chi_Minh', 'Europe/Kiev' => 'Europe/Kyiv',
        'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires', 'Asia/Katmandu' => 'Asia/Kathmandu',
        'Asia/Rangoon' => 'Asia/Yangon', 'Asia/Dacca' => 'Asia/Dhaka', 'Asia/Thimbu' => 'Asia/Thimphu',
        'Asia/Ulan_Bator' => 'Asia/Ulaanbaatar', 'Atlantic/Faeroe' => 'Atlantic/Faroe', 'Pacific/Truk' => 'Pacific/Chuuk',
        'Pacific/Ponape' => 'Pacific/Pohnpei', 'America/Indianapolis' => 'America/Indiana/Indianapolis',
        'America/Louisville' => 'America/Kentucky/Louisville', 'Asia/Istanbul' => 'Europe/Istanbul',
        'Australia/Canberra' => 'Australia/Sydney', 'US/Pacific' => 'America/Los_Angeles', 'US/Eastern' => 'America/New_York',
        'US/Central' => 'America/Chicago', 'US/Mountain' => 'America/Denver', 'US/Alaska' => 'America/Anchorage',
        'US/Hawaii' => 'Pacific/Honolulu', 'Etc/UTC' => 'UTC', 'Etc/GMT' => 'UTC',
    ];

    /** Is this a valid IANA zone id (canonical or a known legacy name)? */
    public static function valid(mixed $zone): bool
    {
        return self::normalize($zone) !== null;
    }

    /** A valid, canonical IANA id, or null. Legacy names map to their canonical id; abbreviations and offsets are rejected. */
    public static function clean(mixed $zone): ?string
    {
        return self::normalize($zone);
    }

    private static function normalize(mixed $zone): ?string
    {
        if (! is_string($zone) || $zone === '' || strlen($zone) > 64) {
            return null;
        }
        if (in_array($zone, self::identifiers(), true)) {
            return $zone;
        }
        // Region/City shaped only: no "EST", "+05:00" or "GMT+5".
        if (! preg_match('#^[A-Za-z]+(/[A-Za-z0-9_+-]+)+$#', $zone)) {
            return null;
        }
        if (isset(self::ALIASES[$zone])) {
            $to = self::ALIASES[$zone];

            return in_array($to, self::identifiers(), true) ? $to : null;
        }
        try {
            $tz = new DateTimeZone($zone);
        } catch (\Throwable) {
            return null;
        }
        // PHP knows it (a backward-compatible link): use the listed id at the same place, else keep it.
        $loc = $tz->getLocation();
        if ($loc && $loc['country_code'] !== '??') {
            foreach (DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $loc['country_code']) as $id) {
                $l = (new DateTimeZone($id))->getLocation();
                if ($l && $l['latitude'] === $loc['latitude'] && $l['longitude'] === $loc['longitude']) {
                    return $id;
                }
            }
        }

        return $zone;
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
        return self::$inRequest && self::$forcedUtc === 0 ? self::$detected : null;
    }

    /** The signed-in user's saved zone, or null (not signed in, nothing saved, or not valid). */
    public static function saved(): ?string
    {
        if (! self::$inRequest || self::$forcedUtc > 0) {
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
