@props(['name', 'label', 'type' => 'text', 'value' => null, 'help' => null])

{{-- A labelled input with its validation error, built from <x-foundation::input>. --}}
<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-gray-700">{{ $label }}</label>
    <x-foundation::input :id="$name" :name="$name" :type="$type" :value="$type === 'password' ? null : old($name, $value)"
        {{ $attributes->merge(['class' => 'mt-1 block w-full']) }} />
    @if ($help)
        <p class="mt-1 text-xs text-gray-500">{{ $help }}</p>
    @endif
    @error($name)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
