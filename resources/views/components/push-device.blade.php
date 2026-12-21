@props(['level' => 'h2'])

{{--
    "This device" push controls: turn web push on or off for the current browser. This is the
    settings-page home of the switch. To ask people in the flow of the app first, use
    <x-foundation::push-prompt />, which explains before the browser's own permission prompt appears.
    Needs resources/js/push.js (foundation:install --push). Buttons follow the app's own style.
    The heading is a section heading (h2); pass level="h3" when it sits under another heading.
--}}
<div x-data="pushDevice(@js(config('webpush.vapid.public_key')))" x-init="init()" {{ $attributes->merge(['class' => 'space-y-3']) }}>
    @if ($level === 'h3')
        <h3 class="text-sm font-semibold text-gray-900">{{ __('This device') }}</h3>
    @else
        <h2 class="text-base font-semibold text-gray-900">{{ __('This device') }}</h2>
    @endif
    <p class="text-sm text-gray-600" x-text="message"></p>

    <template x-if="supported">
        <div class="space-y-3">
            <div x-show="!denied" class="flex flex-wrap items-center gap-2">
                <x-foundation::button variant="secondary" x-show="!subscribed" x-on:click="enable()" x-bind:disabled="busy">
                    {{ __('Turn on for this device') }}
                </x-foundation::button>
                <x-foundation::button variant="secondary" x-show="subscribed" x-on:click="disable()" x-bind:disabled="busy">
                    {{ __('Turn off for this device') }}
                </x-foundation::button>

                @if (\Illuminate\Support\Facades\Route::has('foundation.notifications.test'))
                    <form method="POST" action="{{ route('foundation.notifications.test') }}" x-show="subscribed">
                        @csrf
                        <x-foundation::button type="submit" variant="secondary">{{ __('Send a test') }}</x-foundation::button>
                    </form>
                @endif
            </div>

            <p x-show="denied" x-cloak class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {{ __('Your browser is blocking notifications from this site, and a site cannot undo that itself. To turn them on, open the site settings from the lock or tune icon beside the address bar, set Notifications to Allow, then reload this page.') }}
            </p>
        </div>
    </template>
</div>
