{{--
    Reports the browser's time zone in the `foundation_tz` cookie (SameSite=Lax, 1 year) so the
    server can show times in it, signed in or not. Put once in the layout's <head> or end of <body>.
    The first request has no cookie yet and shows UTC.
--}}
<script @if (isset($nonce)) nonce="{{ $nonce }}" @endif>
    (function () {
        try {
            var zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (zone && document.cookie.indexOf('{{ \Sunlit\Foundation\Support\Timezone::COOKIE }}=' + encodeURIComponent(zone)) === -1) {
                document.cookie = '{{ \Sunlit\Foundation\Support\Timezone::COOKIE }}=' + encodeURIComponent(zone) + '; path=/; max-age=31536000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
            }
        } catch (e) {}
    })();
</script>
