<x-dynamic-component :component="$layout" :title="__('Site')">
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('Admin') }}
            </a>
            <x-foundation::page-header :title="__('Site')" :subtitle="__('The name of this site and who may create an account.')" class="!mb-0" />
        </div>

        <x-foundation::flash />

        <x-foundation::card class="p-4 sm:p-6">
            <form method="POST" action="{{ route('foundation.admin.site.save') }}" class="space-y-5">
                @csrf

                @if ($registration->managesName())
                    <div>
                        <label for="site_name" class="block text-sm font-medium text-gray-700">{{ __('Site name') }}</label>
                        <x-foundation::input id="site_name" name="site_name" type="text" :value="old('site_name', $name)" required maxlength="80" class="mt-1 block w-full" />
                        @error('site_name')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                @if ($modes !== [])
                    <fieldset>
                        <legend class="block text-sm font-medium text-gray-700">{{ __('Who may create an account?') }}</legend>
                        <div class="mt-2 space-y-2">
                            @foreach ($modes as $option)
                                <x-foundation::choice name="registration_mode" :value="$option->value" :label="__($option->label())" :description="__($option->description())"
                                    :checked="old('registration_mode', $mode->value) === $option->value" />
                            @endforeach
                        </div>
                        @error('registration_mode')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </fieldset>
                @endif

                <x-foundation::button>{{ __('Save') }}</x-foundation::button>
            </form>
        </x-foundation::card>
    </x-foundation::page>
</x-dynamic-component>
