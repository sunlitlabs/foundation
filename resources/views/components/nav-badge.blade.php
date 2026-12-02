@props([
    // A number, or a closure returning one (so a menu only works it out for items it shows).
    'count' => null,
    // attention (red: needs action), accent (the app's --foundation-accent) or neutral.
    'tone' => 'attention',
    // Spoken to screen readers; defaults to "N need your attention".
    'label' => null,
])

{{--
    A count pill for a menu item, to say something needs action. Shows nothing at zero or when
    the count is missing, and "99+" past 99. Put it at the end of the link:
    <x-foundation::nav-badge :count="$item['badge'] ?? null" class="ms-auto" />.
    A closure that throws counts as zero, so a broken counter can never take the menu down.
--}}
@php
    $number = (int) ($count instanceof \Closure ? rescue($count, 0, false) : $count);
    $colors = match ($tone) {
        'accent' => 'bg-[color:var(--foundation-accent,#2563eb)] text-white',
        'neutral' => 'bg-white/15 text-white',
        default => 'bg-red-600 text-white',
    };
@endphp
@if ($number > 0)
    <span {{ $attributes->merge(['class' => 'inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1.5 text-xs font-bold leading-none tabular-nums '.$colors]) }}>
        <span aria-hidden="true">{{ $number > 99 ? '99+' : $number }}</span>
        <span class="sr-only">{{ $label ?? trans_choice(':count needs your attention|:count need your attention', $number) }}</span>
    </span>
@endif
