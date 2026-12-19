{{--
    Put once in each layout, at the END of <body>, after the content.

    Why: times are rendered on the server in the zone it knows (saved setting, else the
    `foundation_tz` cookie, else UTC). On a first visit there is no cookie yet, so for people without
    a saved zone this script rewrites <time data-foundation-time> into the browser's zone as soon as
    the page is parsed, before it is seen, and sets the cookie so server and browser agree from then
    on. It does the same after wire:navigate and Livewire updates, and keeps relative times current
    (no polling). Pass nonce="..." when the app uses a CSP nonce.
--}}
<x-foundation::timezone-detect :nonce="$nonce ?? null" />
<script data-navigate-once @if (isset($nonce)) nonce="{{ $nonce }}" @endif>
{{ \Sunlit\Foundation\Support\Time::script() }}
</script>
