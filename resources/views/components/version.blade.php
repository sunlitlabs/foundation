@props(['name' => null, 'foundation' => true])

{{--
    A small "which build is this" line for a sidebar or footer: the app's version (APP_VERSION,
    or branch@commit from the checkout) and, optionally, the foundation version. Inherits the
    surrounding text colour; pass a class to tone it down.
--}}
@php
    $app = \Sunlit\Foundation\Support\AppVersion::app();
    $label = \Sunlit\Foundation\Support\AppVersion::label();
    $package = \Sunlit\Foundation\Support\AppVersion::foundation();
    $detail = collect([
        ($name ?? config('app.name')).' '.$label,
        $app['version'] !== null && $app['commit'] !== null ? __('commit :commit', ['commit' => $app['commit']]) : null,
        $app['built'] !== null && ! str_starts_with($label, 'built ') ? __('assets built :time UTC', ['time' => $app['built']]) : null,
        $foundation ? 'foundation '.$package : null,
    ])->filter()->implode(' · ');
@endphp
<p {{ $attributes->merge(['class' => 'truncate text-xs tabular-nums opacity-70']) }} title="{{ $detail }}" data-version="{{ $label }}">
    {{ $name ?? config('app.name') }} {{ $label }}@if ($foundation)<span aria-hidden="true"> · </span><span class="sr-only">, </span>foundation {{ $package }}@endif
</p>
