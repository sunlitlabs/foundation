<x-dynamic-component :component="$layout" :title="__('Setup')">
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('System') }}
            </a>
            <x-foundation::page-header :title="__('Setup')" :subtitle="__('Keys and connections for :app. A value saved here wins; leave a box empty to use the environment\'s.', ['app' => config('app.name')])" class="!mb-0" />
        </div>

        <x-foundation::flash />

        @unless ($available)
            <x-foundation::card class="p-4 text-sm text-amber-800 sm:p-6">{{ __('There is no settings table yet, so nothing can be saved here. Run php artisan migrate, or set these in the environment.') }}</x-foundation::card>
        @endunless

        @forelse ($groups as $key => $group)
            <x-foundation::card class="p-4 sm:p-6" id="{{ $key }}">
                <h2 class="text-base font-semibold text-gray-900">{{ $group['label'] }}</h2>
                <p class="mt-0.5 text-sm text-gray-600">{{ $group['description'] }}</p>

                <form method="POST" action="{{ route('foundation.admin.setup.save', $key) }}" class="mt-4 space-y-4" autocomplete="off">
                    @csrf
                    @foreach ($group['fields'] as $name => $field)
                        @php
                            $fieldState = $state[$key][$name];
                            $secret = (bool) ($field['secret'] ?? false);
                            $source = $fieldState['source'];
                            $type = $field['type'] ?? 'text';
                            $id = $key.'-'.$name;
                        @endphp
                        <div>
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <label for="{{ $id }}" class="block text-sm font-medium text-gray-700">{{ $field['label'] }}</label>
                                @if ($source)
                                    <span class="text-xs text-gray-500">{{ $source === 'saved' ? __('Saved here') : __('From the environment') }}</span>
                                @else
                                    <span class="text-xs text-gray-500">{{ __('Not set') }}</span>
                                @endif
                            </div>
                            @if ($type === 'select')
                                <select id="{{ $id }}" name="{{ $name }}" class="mt-1 block min-h-11 w-full rounded-md border-gray-300 shadow-sm">
                                    @foreach ($field['options'] as $optionValue => $optionLabel)
                                        <option value="{{ $optionValue }}" @selected((string) old($name, $source === 'saved' ? $fieldState['value'] : '') === (string) $optionValue)>{{ $optionLabel }}</option>
                                    @endforeach
                                </select>
                            @elseif ($secret)
                                <x-foundation::input :id="$id" :name="$name" type="password" autocomplete="new-password" :placeholder="$source ? __('•••••••• (leave empty to keep it)') : ''" class="mt-1 block w-full" />
                            @else
                                <x-foundation::input :id="$id" :name="$name" :type="$type === 'url' ? 'url' : 'text'" :value="old($name, $source === 'saved' ? $fieldState['value'] : null)" :placeholder="$fieldState['value'] ?? ($field['placeholder'] ?? '')" class="mt-1 block w-full" />
                            @endif
                            @if (! empty($field['help']))
                                <p class="mt-1 text-xs text-gray-500">{{ $field['help'] }}</p>
                            @endif
                            @error($name)
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <x-foundation::button :disabled="! $available">{{ __('Save') }}</x-foundation::button>
                        @if ($key === 'switchboard' && $textingUrl)
                            <a href="{{ $textingUrl }}" class="text-sm font-medium text-gray-600 underline hover:text-gray-900">{{ __('Check the connection') }}</a>
                        @endif
                    </div>
                </form>

                @if ($available && collect($state[$key])->contains(fn ($f) => $f['source'] === 'saved'))
                    <form method="POST" action="{{ route('foundation.admin.setup.clear', $key) }}" class="mt-2 border-t border-gray-100 pt-3">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="min-h-11 text-sm text-gray-500 underline hover:text-gray-800">{{ __('Forget what is saved here and use the environment') }}</button>
                    </form>
                @endif
            </x-foundation::card>
        @empty
            <x-foundation::card class="p-4 text-sm text-gray-600 sm:p-6">{{ __('Nothing to set up here yet.') }}</x-foundation::card>
        @endforelse
    </x-foundation::page>
</x-dynamic-component>
