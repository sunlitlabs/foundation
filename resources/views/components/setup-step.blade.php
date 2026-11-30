@props(['number'])

{{-- A numbered step heading on the setup page. App sections get $step to pass in. --}}
<legend {{ $attributes->merge(['class' => 'mb-3 flex items-center gap-2 text-sm font-semibold text-gray-900']) }}>
    <span class="grid h-6 w-6 place-items-center rounded-full bg-[color:var(--foundation-accent,#111827)] text-xs text-white">{{ $number }}</span>
    {{ $slot }}
</legend>
