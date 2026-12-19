@php($step = 0)
<x-dynamic-component :component="$layout" :title="__('Set up :app', ['app' => config('app.name')])">
    <x-foundation::unsaved-changes />
    <div class="space-y-6">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('First-time setup') }}</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-gray-900">{{ __('Welcome to :app', ['app' => config('app.name')]) }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('Create the first account. It becomes the system admin, and this page goes away once it exists.') }}</p>
        </div>

        <form x-data x-unsaved method="POST" action="{{ route('foundation.setup.store') }}" class="space-y-8">
            @csrf

            @if ($siteName !== null)
                @php($step++)
                <fieldset class="space-y-4">
                    <x-foundation::setup-step :number="$step">{{ __('Your site') }}</x-foundation::setup-step>
                    <x-foundation::field name="site_name" :label="__('Site name')" :value="$siteName" required autofocus
                        :help="__('Shown in the header and emails. You can change it later.')" />
                </fieldset>
            @endif

            @php($step++)
            <fieldset class="space-y-4">
                <x-foundation::setup-step :number="$step">{{ __('Your admin account') }}</x-foundation::setup-step>
                <x-foundation::field name="name" :label="__('Your name')" required autocomplete="name" :autofocus="$siteName === null" />
                <x-foundation::field name="email" type="email" :label="__('Email')" required autocomplete="username" />
                <x-foundation::field name="password" type="password" :label="__('Password')" required autocomplete="new-password" />
                <x-foundation::field name="password_confirmation" type="password" :label="__('Confirm password')" required autocomplete="new-password" />
            </fieldset>

            @if ($modes !== [])
                @php($step++)
                <fieldset>
                    <x-foundation::setup-step :number="$step">{{ __('Who can sign up?') }}</x-foundation::setup-step>
                    <div class="space-y-2">
                        @foreach ($modes as $mode)
                            <x-foundation::choice name="registration_mode" :value="$mode->value" :label="__($mode->label())"
                                :description="__($mode->description())" :checked="old('registration_mode', $defaultMode) === $mode->value" />
                        @endforeach
                    </div>
                    <p class="mt-2 text-xs text-gray-500">{{ __('You can change this later.') }}</p>
                    @error('registration_mode')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </fieldset>
            @endif

            @foreach ($sections as $section)
                @php($step++)
                @include($section['view'], $section['data'] + ['step' => $step])
            @endforeach

            <x-foundation::button class="w-full justify-center">{{ __('Create admin and finish') }}</x-foundation::button>
        </form>
    </div>
</x-dynamic-component>
