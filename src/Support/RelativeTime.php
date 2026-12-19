<?php

namespace Sunlit\Foundation\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * A moment in words relative to now, past and future: "just now", "5 minutes ago", "in about 2 hours".
 * English only. The browser twin is resources/assets/foundation-time.js (`FoundationTime.relative`);
 * both implement this table and are held to the same answers by tests/fixtures/relative-time.json.
 * Change a threshold in both files, the README table and the fixture together.
 *
 * Let d be the whole seconds between the two moments (sub-second parts are dropped, the sign only picks
 * "ago" or "in"). Integer maths only, so PHP and JS cannot disagree on a rounding.
 *
 *   d                       words                      N
 *   0 - 44 s                just now                   (both directions)
 *   45 - 89 s               a minute
 *   90 s - 44 min 59 s      N minutes                  round(d / 60), half up: 2 - 45
 *   45 - 89 min             about an hour
 *   90 min - 21 h 59 min    about N hours              round(d / 3600), half up: 2 - 22
 *   22 h - 47 h 59 min      about 1 day
 *   2 - 6 days              about N days               floor(d / 1 day)
 *   7 - 29 days             about N weeks              floor(d / 7 days): 1 - 4
 *   30 - 364 days           about N months             floor(d / 30 days), at most 11
 *   365 days and over       over a year
 *
 * Why: the first bands follow the familiar "time ago in words" cut-offs. Minutes and hours round to the
 * nearest because a person reads "about 2 hours" for 1 h 40; from days up the number truncates, so a
 * thing is never described as older (or further off) than it is. "about 1 day" runs to 48 h so the
 * day band never starts at "1 days" or "about 2 days" for 36 h. A month is 30 days and a year 365:
 * calendar-exact months are not worth a parity risk for a vague phrase.
 */
class RelativeTime
{
    /** All wording lives here. `{n}` is the number; a band that can only be 1 has its own singular entry. */
    public const WORDS = [
        'now' => 'just now',
        'minute' => 'a minute',
        'minutes' => '{n} minutes',
        'hour' => 'about an hour',
        'hours' => 'about {n} hours',
        'day' => 'about 1 day',
        'days' => 'about {n} days',
        'week' => 'about 1 week',
        'weeks' => 'about {n} weeks',
        'month' => 'about 1 month',
        'months' => 'about {n} months',
        'year' => 'over a year',
        'past' => '{text} ago',
        'future' => 'in {text}',
    ];

    /** @param  DateTimeInterface|string|int  $when  A Carbon/DateTime, a parseable string, or a Unix timestamp in seconds. */
    public static function describe(DateTimeInterface|string|int $when, DateTimeInterface|string|int|null $now = null): string
    {
        $diff = self::seconds($now ?? CarbonImmutable::now()) - self::seconds($when);
        $d = abs($diff);

        $text = self::phrase($d);

        if ($d < 45) {
            return $text;
        }

        return strtr(self::WORDS[$diff < 0 ? 'future' : 'past'], ['{text}' => $text]);
    }

    private static function phrase(int $d): string
    {
        $w = self::WORDS;
        $n = fn (string $key, int $count) => str_replace('{n}', (string) $count, $w[$key]);

        return match (true) {
            $d < 45 => $w['now'],
            $d < 90 => $w['minute'],
            $d < 2700 => $n('minutes', intdiv($d + 30, 60)),
            $d < 5400 => $w['hour'],
            $d < 79200 => $n('hours', intdiv($d + 1800, 3600)),
            $d < 172800 => $w['day'],
            $d < 604800 => $n('days', intdiv($d, 86400)),
            $d < 1209600 => $w['week'],
            $d < 2592000 => $n('weeks', intdiv($d, 604800)),
            $d < 5184000 => $w['month'],
            $d < 31536000 => $n('months', min(11, intdiv($d, 2592000))),
            default => $w['year'],
        };
    }

    private static function seconds(DateTimeInterface|string|int $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        return ($value instanceof DateTimeInterface ? $value : CarbonImmutable::parse($value))->getTimestamp();
    }
}
