@props(['title', 'subtitle' => null, 'eyebrow' => null])

{{--
    A page title for package screens: renders the app's <x-page-header> (title, subtitle, eyebrow,
    an optional actions slot) when it has one, otherwise a neutral heading.
--}}
@php
    $appHas = view()->exists('components.page-header') || class_exists('App\\View\\Components\\PageHeader');
@endphp
@if ($appHas)
    <x-dynamic-component component="page-header" :title="$title" :subtitle="$subtitle" :eyebrow="$eyebrow" {{ $attributes }}>
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
    </x-dynamic-component>
@else
    <div {{ $attributes->merge(['class' => 'mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between']) }}>
        <div class="min-w-0">
            @if ($eyebrow)
                <p class="mb-1 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $eyebrow }}</p>
            @endif
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900">{{ $title }}</h1>
            @if ($subtitle)
                <p class="mt-1 max-w-2xl text-sm text-gray-600">{{ $subtitle }}</p>
            @endif
        </div>
        @isset($actions)
            <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>
@endif
