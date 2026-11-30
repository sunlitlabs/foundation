@props(['variant' => 'primary', 'type' => null])

{{--
    A button in the app's own style: renders the app's <x-primary-button> / <x-secondary-button>
    (Breeze names) when it has them, otherwise a neutral fallback. Package screens use this so
    they match each app's theme.
--}}
@php
    $component = $variant === 'secondary' ? 'secondary-button' : 'primary-button';
    $type ??= $variant === 'secondary' ? 'button' : 'submit';
    $appHas = view()->exists('components.'.$component) || class_exists('App\\View\\Components\\'.\Illuminate\Support\Str::studly($component));
@endphp
@if ($appHas)
    <x-dynamic-component :component="$component" :type="$type" {{ $attributes }}>{{ $slot }}</x-dynamic-component>
@elseif ($variant === 'secondary')
    <button type="{{ $type }}" {{ $attributes->merge(['class' => 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2']) }}>{{ $slot }}</button>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md border border-transparent bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2']) }}>{{ $slot }}</button>
@endif
