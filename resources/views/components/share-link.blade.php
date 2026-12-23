@props([
    'url',
    // The words that go with the link, without it.
    'text' => null,
    'email' => null,
    'phone' => null,
    'subject' => null,
    // Show the QR code straight away.
    'qr' => false,
])

{{--
    One link, shared any way the person likes: copy it, the device's share sheet, a text or
    email from their own phone or mail app (no provider needed), or a QR code to scan.
--}}
@php
    $text ??= __('Join me on :app', ['app' => config('app.name')]);
    $body = $text.' '.$url;
    $button = 'inline-flex min-h-11 items-center justify-center rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50';
@endphp
<x-foundation::actions-script />
<div {{ $attributes->merge(['class' => 'space-y-2']) }} x-data="{ copied: false, qr: {{ $qr ? 'true' : 'false' }} }">
    <input type="text" readonly value="{{ $url }}" data-foundation-select-on-focus aria-label="{{ __('Link') }}" class="block w-full rounded-md border-gray-200 bg-gray-50 font-mono text-xs text-gray-700">
    <div class="flex flex-wrap gap-2">
        <button type="button" class="{{ $button }}"
                x-on:click="navigator.share ? navigator.share({ text: {{ \Illuminate\Support\Js::from($text) }}, url: {{ \Illuminate\Support\Js::from($url) }} }).catch(() => {}) : (navigator.clipboard?.writeText({{ \Illuminate\Support\Js::from($url) }}), copied = true, setTimeout(() => copied = false, 2000))">
            <span x-show="! copied">{{ __('Share or copy') }}</span><span x-show="copied" x-cloak>{{ __('Copied') }}</span>
        </button>
        <a class="{{ $button }}" href="sms:{{ $phone }}?&body={{ rawurlencode($body) }}">{{ __('Text it') }}</a>
        <a class="{{ $button }}" href="mailto:{{ $email }}?subject={{ rawurlencode($subject ?? $text) }}&body={{ rawurlencode($body) }}">{{ __('Email it') }}</a>
        <button type="button" class="{{ $button }}" x-on:click="qr = ! qr" x-bind:aria-expanded="qr">{{ __('QR code') }}</button>
    </div>
    <div x-show="qr" @unless ($qr) x-cloak @endunless class="w-44 rounded-xl border border-gray-200 bg-white p-2 [&_svg]:h-auto [&_svg]:w-full" role="img" aria-label="{{ __('QR code that opens this link') }}">
        {!! \Sunlit\Foundation\Support\QrCode::svg($url) !!}
    </div>
</div>
