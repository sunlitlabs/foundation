{{--
    "This device" push controls: turn web push on or off for the current browser.
    Needs resources/js/push.js (foundation:install --push) and the app's x-secondary-button.
--}}
<div x-data="pushDevice(@js(config('webpush.vapid.public_key')))" x-init="init()" {{ $attributes->merge(['class' => 'space-y-3']) }}>
    <h3 class="text-sm font-semibold text-gray-900">{{ __('This device') }}</h3>
    <p class="text-sm text-gray-600" x-text="message"></p>

    <template x-if="supported">
        <div>
            <x-secondary-button type="button" x-show="!subscribed" x-on:click="enable()" x-bind:disabled="busy">
                {{ __('Turn on for this device') }}
            </x-secondary-button>
            <x-secondary-button type="button" x-show="subscribed" x-on:click="disable()" x-bind:disabled="busy">
                {{ __('Turn off for this device') }}
            </x-secondary-button>
        </div>
    </template>
</div>
