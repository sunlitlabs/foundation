/*
 * FoundationTime.relative(date, now): a moment in words relative to now, past and future.
 * Same algorithm and wording as Sunlit\Foundation\Support\RelativeTime (PHP); the thresholds are the
 * table in that class and in the README "Relative time", and tests/fixtures/relative-time.json holds
 * both to the same answers. Change them together.
 *
 * date and now: a Date, an ISO 8601 string, or milliseconds since the epoch (JS convention; PHP takes
 * seconds). now defaults to the current time. Only whole seconds count; integer maths keeps rounding
 * identical to PHP. English only; all wording is in WORDS.
 *
 * FoundationTime.format(date, 'date'|'time'|'datetime', zone) and FoundationTime.title(date, zone) are
 * the twins of Support\Time in PHP (tests/fixtures/time-format.json).
 *
 * FoundationTime.start() looks after the <time data-foundation-time> elements of the page (see
 * <x-foundation::time-script />): data-foundation-zone="browser" ones are rewritten in the browser's
 * zone, "relative" ones are kept current. It only writes inside those elements, only when something
 * differs, and fires no input or change events, so the unsaved-changes guard never sees it.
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

    var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    var formatters = {};

    function pad(value) {
        return (value < 10 ? '0' : '') + value;
    }

    // The wall clock of a moment in a zone. Only numbers are taken from Intl: the wording is ours,
    // because browsers differ in their separators and zone names.
    function wall(date, zone) {
        var at = seconds(date) * 1000;
        var f = formatters[zone] || (formatters[zone] = new Intl.DateTimeFormat('en-US', {
            timeZone: zone, hourCycle: 'h23',
            year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric'
        }));
        var p = {};
        f.formatToParts(new Date(at)).forEach(function (part) { p[part.type] = Number(part.value); });
        p.hour = p.hour % 24;
        var utc = Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second);
        p.weekday = new Date(utc).getUTCDay();
        p.offset = Math.round((utc - at) / 60000);
        p.clock = (p.hour % 12 || 12) + ':' + pad(p.minute) + ' ' + (p.hour < 12 ? 'AM' : 'PM');

        return p;
    }

    function format(date, kind, zone) {
        var p = wall(date, zone);
        var day = MONTHS[p.month - 1].slice(0, 3) + ' ' + p.day + ', ' + p.year;

        return kind === 'date' ? day : kind === 'time' ? p.clock : day + ', ' + p.clock;
    }

    function title(date, zone) {
        var p = wall(date, zone);
        var o = Math.abs(p.offset);
        var offset = p.offset === 0 ? 'UTC' : 'UTC' + (p.offset < 0 ? '-' : '+') + pad(div(o, 60)) + ':' + pad(o % 60);

        return DAYS[p.weekday] + ', ' + MONTHS[p.month - 1] + ' ' + p.day + ', ' + p.year + ' at ' + p.clock + ' (' + offset + ')';
    }

    // The page ----------------------------------------------------------------------------------
    var SELECTOR = 'time[data-foundation-time]';

    function write(el, text) {
        if (el && el.textContent !== text) el.textContent = text;
    }

    // Visually hidden but still read aloud. Set property by property: a strict CSP blocks style
    // attributes and <style> elements, not the CSSOM.
    var EXACT_STYLE = {
        position: 'absolute', width: '1px', height: '1px', margin: '-1px', overflow: 'hidden',
        clip: 'rect(0 0 0 0)', whiteSpace: 'nowrap', userSelect: 'none'
    };

    function reveal(el) {
        if (! el || ! el.hasAttribute('hidden')) return;
        Object.keys(EXACT_STYLE).forEach(function (key) { el.style[key] = EXACT_STYLE[key]; });
        el.removeAttribute('hidden');
    }

    function browserZone() {
        try { return Intl.DateTimeFormat().resolvedOptions().timeZone || null; } catch (e) { return null; }
    }

    function update(el, zone) {
        // Inside an editor the markup is the person's content: leave it.
        if (el.closest('[contenteditable]:not([contenteditable="false"])')) return;
        var at = el.getAttribute('datetime');
        var kind = el.getAttribute('data-foundation-time');
        if (isNaN(Date.parse(at))) return;
        var exact = el.getAttribute('title') || '';
        try {
            if (zone && el.getAttribute('data-foundation-zone') === 'browser') {
                exact = title(at, zone);
                if (el.getAttribute('title') !== exact) el.setAttribute('title', exact);
                if (kind !== 'relative') write(el, format(at, kind, zone));
            }
        } catch (e) { /* a zone this browser cannot format: keep the server's text */ }
        if (kind === 'relative') {
            write(el.querySelector('[data-foundation-words]'), relative(at));
            var spoken = el.querySelector('[data-foundation-exact]');
            write(spoken, ', ' + exact);
            reveal(spoken);
        }
    }

    // How long until a relative time may read differently: often when recent, rarely when old.
    function delay(at) {
        var d = Math.abs(seconds(Date.now()) - seconds(at));

        return d < 3600 ? 30000 : d < 86400 ? 60000 : 3600000;
    }

    var started = false;

    function start() {
        if (started || typeof document === 'undefined') return;
        started = true;
        var zone = browserZone();
        var timer = null;
        var queued = false;

        function refresh() {
            queued = false;
            clearTimeout(timer);
            var next = null;
            Array.prototype.forEach.call(document.querySelectorAll(SELECTOR), function (el) {
                update(el, zone);
                if (el.getAttribute('data-foundation-time') === 'relative') {
                    var d = delay(el.getAttribute('datetime'));
                    if (! isNaN(d) && (next === null || d < next)) next = d;
                }
            });
            // Nothing relative, or a hidden tab: no timer at all.
            if (next !== null && ! document.hidden) timer = setTimeout(refresh, next);
        }
        function queue() {
            if (queued) return;
            queued = true;
            Promise.resolve().then(refresh); // before the next paint
        }

        // Livewire updates and morphs, wire:navigate body swaps, Alpine and anything else that
        // brings in or overwrites a time. Our own writes queue one more pass, which changes nothing.
        new MutationObserver(function (records) {
            var relevant = records.some(function (r) {
                var target = r.target.nodeType === 1 ? r.target : r.target.parentElement;
                if (target && target.closest(SELECTOR)) return true;
                return Array.prototype.some.call(r.addedNodes, function (n) {
                    return n.nodeType === 1 && (n.matches(SELECTOR) || n.querySelector(SELECTOR));
                });
            });
            if (relevant) queue();
        }).observe(document.documentElement, {
            subtree: true, childList: true, characterData: true,
            attributes: true, attributeFilter: ['hidden', 'datetime', 'title', 'data-foundation-time', 'data-foundation-zone']
        });
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) clearTimeout(timer); else refresh();
        });
        document.addEventListener('DOMContentLoaded', refresh);
        document.addEventListener('livewire:navigated', refresh);
        refresh();
    }

    root.FoundationTime = root.FoundationTime || { relative: relative, words: WORDS, format: format, title: title, start: start };
    if (typeof module !== 'undefined' && module.exports) module.exports = root.FoundationTime;
})(typeof window !== 'undefined' ? window : globalThis);
