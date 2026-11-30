@props(['name', 'value', 'label', 'description' => null, 'checked' => false])

{{-- A radio option drawn as a card; the selected one takes the app's --foundation-accent. --}}
<label class="relative block cursor-pointer">
    <input type="radio" name="{{ $name }}" value="{{ $value }}" class="peer sr-only" @checked($checked) {{ $attributes }}>
    <span class="block rounded-lg border border-gray-200 bg-white px-4 py-3 transition hover:border-gray-300 peer-checked:border-[color:var(--foundation-accent,#111827)] peer-checked:ring-1 peer-checked:ring-[color:var(--foundation-accent,#111827)] peer-focus-visible:ring-2 peer-focus-visible:ring-[color:var(--foundation-accent,#111827)]">
        <span class="block text-sm font-medium text-gray-900">{{ $label }}</span>
        @if ($description)
            <span class="block text-sm text-gray-600">{{ $description }}</span>
        @endif
    </span>
</label>
