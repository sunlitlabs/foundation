<?php

namespace Sunlit\Foundation\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * Stored UTC moments as the viewer reads them: in Timezone::current() unless a zone is given.
 * The browser twin of these formats is `FoundationTime.format()`/`title()` in
 * resources/assets/foundation-time.js; tests/fixtures/time-format.json holds both to the same text.
 * Change the two files and the fixture together.
 *
 * $when: a Carbon/DateTime, a parseable string (UTC when it carries no zone) or a Unix timestamp in
 * seconds. null (and '') gives null, so a missing value needs no check at the call site.
 */
class Time
{
    public const FORMATS = ['date' => 'M j, Y', 'time' => 'g:i A', 'datetime' => 'M j, Y, g:i A', 'relative' => null];

    public static function date(DateTimeInterface|string|int|null $when, ?string $zone = null): ?string
    {
        return self::local($when, $zone)?->format(self::FORMATS['date']);
    }

    public static function time(DateTimeInterface|string|int|null $when, ?string $zone = null): ?string
    {
        return self::local($when, $zone)?->format(self::FORMATS['time']);
    }

    public static function dateTime(DateTimeInterface|string|int|null $when, ?string $zone = null): ?string
    {
        return self::local($when, $zone)?->format(self::FORMATS['datetime']);
    }

    /** The exact date, time and offset: "Saturday, December 19, 2026 at 3:30 PM (UTC+01:00)". */
    public static function title(DateTimeInterface|string|int|null $when, ?string $zone = null): ?string
    {
        $local = self::local($when, $zone);

        if ($local === null) {
            return null;
        }

        $offset = $local->format('P');

        return $local->format('l, F j, Y \a\t g:i A').' ('.($offset === '+00:00' ? 'UTC' : 'UTC'.$offset).')';
    }

    /**
     * The `<time>` element behind <x-foundation::time> and @foundationTime; empty for null.
     * $attributes is ready-made HTML (a component's attribute bag) added to the element.
     *
     * Without an explicit $zone, a viewer with no saved zone is marked data-foundation-zone="browser":
     * the script of <x-foundation::time-script /> then rewrites it in the browser's own zone, which the
     * server may not know yet (first visit) or may know from a stale cookie (travel).
     */
    public static function html(DateTimeInterface|string|int|null $when, string $format = 'datetime', ?string $zone = null, string $attributes = ''): HtmlString
    {
        if (! array_key_exists($format, self::FORMATS)) {
            throw new InvalidArgumentException("Unknown time format [{$format}]: use date, time, datetime or relative.");
        }

        $at = self::parse($when);

        if ($at === null) {
            return new HtmlString('');
        }

        $browser = $zone === null && Timezone::saved() === null;
        $title = e(self::title($at, $zone));

        // A strict style-src blocks style attributes, nonce or not. Under Vite's CSP nonce, leave it off: the
        // sr-only class and the time script's stylesheet hide the copy. Elsewhere the attribute does not
        // depend on the app's CSS or on the script being there.
        $hide = Vite::cspNonce() === null
            ? ' style="position:absolute;width:1px;height:1px;margin:-1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;user-select:none"'
            : '';

        $body = match ($format) {
            'relative' => '<span data-foundation-words>'.e(RelativeTime::describe($at)).'</span>'
                // The title only shows on hover; this says the same to screen readers.
                .'<span data-foundation-exact class="sr-only select-none"'.$hide.'>, '.$title.'</span>',
            default => e(self::local($at, $zone)->format(self::FORMATS[$format])),
        };

        return new HtmlString('<time datetime="'.Utc::iso($at).'" title="'.$title.'" data-foundation-time="'.$format.'"'
            .($browser ? ' data-foundation-zone="browser"' : '')
            .($attributes === '' ? '' : ' '.$attributes)
            .'>'.$body.'</time>');
    }

    /**
     * A translated line with a time inside it: sentence(__('edited :when'), $at, 'relative') puts the
     * <time> element where ':when' (the line's first placeholder) is, and escapes the rest.
     */
    public static function sentence(string $line, DateTimeInterface|string|int|null $when, string $format = 'datetime'): HtmlString
    {
        return new HtmlString(preg_replace_callback('/:\w+/', fn () => (string) self::html($when, $format), e($line), 1));
    }

    /** The browser side, for <x-foundation::time-script /> to inline: nothing to publish or bundle. */
    public static function script(): HtmlString
    {
        return new HtmlString(file_get_contents(__DIR__.'/../../resources/assets/foundation-time.js')."\nFoundationTime.start();");
    }

    private static function parse(DateTimeInterface|string|int|null $when): ?CarbonImmutable
    {
        return match (true) {
            $when === null, $when === '' => null,
            $when instanceof DateTimeInterface => CarbonImmutable::instance($when),
            is_int($when) => CarbonImmutable::createFromTimestampUTC($when),
            default => CarbonImmutable::parse($when, 'UTC'),
        };
    }

    private static function local(DateTimeInterface|string|int|null $when, ?string $zone): ?CarbonImmutable
    {
        return self::parse($when)?->setTimezone($zone ?? Timezone::current())->locale('en');
    }
}
