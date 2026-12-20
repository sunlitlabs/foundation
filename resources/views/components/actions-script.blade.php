@props(['nonce' => null])

{{--
    Behaviour for data-foundation-confirm="message" (ask before a form is sent),
    data-foundation-submit-on-change (a filter select) and data-foundation-select-on-focus.
    Foundation's screens load it themselves. An external file with a nonce, so it runs under
    script-src 'self' and under a nonce-only policy. Defaults to Vite::cspNonce().
--}}
@php($nonce ??= \Illuminate\Support\Facades\Vite::cspNonce())
@once('foundation-actions-script')
<script src="{{ \Sunlit\Foundation\Support\Script::url() }}" data-navigate-once @if ($nonce) nonce="{{ $nonce }}" @endif></script>
@endonce
