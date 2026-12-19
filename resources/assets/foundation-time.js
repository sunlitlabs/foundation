/*
 * FoundationTime.relative(date, now): a moment in words relative to now, past and future.
 * Same algorithm and wording as Sunlit\Foundation\Support\RelativeTime (PHP); the thresholds are the
 * table in that class and in the README "Relative time", and tests/fixtures/relative-time.json holds
 * both to the same answers. Change them together.
 *
 * date and now: a Date, an ISO 8601 string, or milliseconds since the epoch (JS convention; PHP takes
 * seconds). now defaults to the current time. Only whole seconds count; integer maths keeps rounding
 * identical to PHP. English only; all wording is in WORDS.
 */
(function (root) {
    'use strict';

    var WORDS = {
        now: 'just now',
        minute: 'a minute',
        minutes: '{n} minutes',
        hour: 'about an hour',
        hours: 'about {n} hours',
        day: 'about 1 day',
        days: 'about {n} days',
        week: 'about 1 week',
        weeks: 'about {n} weeks',
        month: 'about 1 month',
        months: 'about {n} months',
        year: 'over a year',
        past: '{text} ago',
        future: 'in {text}'
    };

    function seconds(value) {
        var ms = value instanceof Date ? value.getTime() : typeof value === 'number' ? value : Date.parse(value);

        return Math.floor(ms / 1000);
    }

    function n(key, count) {
        return WORDS[key].replace('{n}', String(count));
    }

    function div(a, b) {
        return Math.floor(a / b);
    }

    function phrase(d) {
        if (d < 45) return WORDS.now;
        if (d < 90) return WORDS.minute;
        if (d < 2700) return n('minutes', div(d + 30, 60));
        if (d < 5400) return WORDS.hour;
        if (d < 79200) return n('hours', div(d + 1800, 3600));
        if (d < 172800) return WORDS.day;
        if (d < 604800) return n('days', div(d, 86400));
        if (d < 1209600) return WORDS.week;
        if (d < 2592000) return n('weeks', div(d, 604800));
        if (d < 5184000) return WORDS.month;
        if (d < 31536000) return n('months', Math.min(11, div(d, 2592000)));

        return WORDS.year;
    }

    function relative(date, now) {
        var diff = seconds(now === undefined || now === null ? Date.now() : now) - seconds(date);
        var d = Math.abs(diff);
        var text = phrase(d);

        if (d < 45) return text;

        return WORDS[diff < 0 ? 'future' : 'past'].replace('{text}', text);
    }

    root.FoundationTime = { relative: relative, words: WORDS };
    if (typeof module !== 'undefined' && module.exports) module.exports = root.FoundationTime;
})(typeof window !== 'undefined' ? window : globalThis);
