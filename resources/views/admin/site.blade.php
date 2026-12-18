<x-dynamic-component :component="$layout" :title="__('Site')">
    <x-foundation::unsaved-changes />
    <x-foundation::page class="space-y-5">
        <div>
            <x-foundation::page-header :title="__('Site')" :subtitle="__('The name of this site and who may create an account.')" class="!mb-0" />
        </div>

        <x-foundation::flash />

        <x-foundation::card class="p-4 sm:p-6">
            <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.site.save') }}" class="space-y-5">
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

                @if ($invitations->enabled())
                    <fieldset>
                        <legend class="block text-sm font-medium text-gray-700">{{ __('Who may invite new people?') }}</legend>
                        <div class="mt-2 space-y-2">
                            <x-foundation::choice name="inviters" value="admins" :label="__('Admins only')" :description="__('Others can still ask people to join things, but only admins bring in new accounts.')"
                                :checked="old('inviters', $invitations->inviters()) === 'admins'" />
                            <x-foundation::choice name="inviters" value="members" :label="__('Anyone with an account')" :description="__('Everyone can invite people, including by the join codes they share. Not while sign-up is closed.')"
                                :checked="old('inviters', $invitations->inviters()) === 'members'" />
                        </div>
                    </fieldset>

                    <div>
                        <label for="invite_limit" class="block text-sm font-medium text-gray-700">{{ __('Invitations per person') }}</label>
                        <x-foundation::input id="invite_limit" name="invite_limit" type="number" min="0" max="1000" :value="old('invite_limit', $invitations->limit())" class="mt-1 block w-32" />
                        <p class="mt-1 text-xs text-gray-500">{{ __('How many accounts each person can bring in, for a limited beta. 0 means no limit. Admins are never limited.') }}</p>
                        @error('invite_limit')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    @if (config('foundation.invitations.guests'))
                        <div>
                            <input type="hidden" name="guest_accounts_shown" value="1">
                            <label class="flex min-h-11 items-start gap-3 text-sm">
                                <input type="checkbox" name="guest_accounts" value="1" class="mt-1 rounded border-gray-300" @checked($invitations->guestsMayUpgrade())>
                                <span>
                                    <span class="font-medium text-gray-900">{{ __('People with a personal link may create an account') }}</span>
                                    <span class="block text-gray-600">{{ __('Their link also works as their invitation. Without this, only roles that require an account offer one.') }}</span>
                                </span>
                            </label>
                        </div>
                    @endif
                @endif

                <x-foundation::button>{{ __('Save') }}</x-foundation::button>
            </form>
        </x-foundation::card>
    </x-foundation::page>
</x-dynamic-component>
