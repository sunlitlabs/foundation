{{--
    A text input in the app's own style: the app's <x-text-input> (Breeze) when it has one,
    otherwise a neutral field. Pass any input attributes.
--}}
@php
    $appHas = view()->exists('components.text-input') || class_exists('App\\View\\Components\\TextInput');
@endphp
@if ($appHas)
    <x-dynamic-component component="text-input" {{ $attributes }} />
@else
    <input {{ $attributes->merge(['class' => 'min-h-11 rounded-md border-gray-300 shadow-sm focus:border-gray-500 focus:ring-gray-500']) }}>
@endif
