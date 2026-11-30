{{--
    A surface for package screens in the app's own style: renders the app's <x-card> when it has
    one, otherwise a neutral white card.
--}}
@php
    $appHas = view()->exists('components.card') || class_exists('App\\View\\Components\\Card');
@endphp
@if ($appHas)
    <x-dynamic-component component="card" {{ $attributes }}>{{ $slot }}</x-dynamic-component>
@else
    <div {{ $attributes->merge(['class' => 'rounded-xl border border-gray-200 bg-white shadow-sm']) }}>{{ $slot }}</div>
@endif
