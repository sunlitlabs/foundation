@props(['tone' => 'brand'])

{{--
    A small label chip in the app's own style: renders the app's <x-badge> (passing tone) when it
    has one, otherwise a neutral fallback. tone: brand (the app's colour), warning, neutral.
--}}
@php
    $appHas = view()->exists('components.badge') || class_exists('App\\View\\Components\\Badge');
@endphp
@if ($appHas)
    <x-dynamic-component component="badge" :tone="$tone" {{ $attributes }}>{{ $slot }}</x-dynamic-component>
@else
    <span {{ $attributes->class([
        'inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium',
        'bg-amber-50 text-amber-800' => $tone === 'warning',
        'bg-gray-100 text-gray-700' => $tone !== 'warning',
    ]) }}>{{ $slot }}</span>
@endif
