@props([
    'title' => __('Want a heads-up when something needs you?'),
    'body' => __('We can send a notification to this device. Your browser will ask you to confirm after you choose Turn on, and you can switch it off any time in your settings.'),
    // Milliseconds to wait after the page loads before asking. Use 0 to ask at once.
    'delay' => 4000,
    // Days to stay quiet after the first and second "Not now". A third one stops asking for good.
    'snooze' => [14, 60],
])

{{--
    Asks before asking. Browsers let a site show their notification prompt once: if someone says
    no to it, it is blocked for good and only the browser's settings can undo it. So this card
    explains first, in the app's own words, and only calls the browser's prompt after the person
    picks "Turn on". "Not now" never touches the browser's permission, so we can ask again later.

    Put it once in the layout. It stays hidden unless this browser can get push, the person has
    not already turned it on, blocked it, or switched push off in their notification settings, and
    they have not asked us to wait. Ask at a good moment instead of on load (right after they join
    a group, say) by dispatching a browser event: $dispatch('ask-notifications').

    Needs resources/js/push.js (foundation:install --push).
--}}
@php($user = auth()->user())
@if ($user && filled(config('webpush.vapid.public_key')) && (! method_exists($user, 'wantsPush') || $user->wantsPush()))
    <div x-data="(() => {
            const base = window.pushDevice ? window.pushDevice(@js(config('webpush.vapid.public_key'))) : { supported: false, async init() {} };
            const storeKey = 'foundation.push.ask.{{ $user->getAuthIdentifier() }}';
            const snooze = @js(array_values($snooze));
            const delay = {{ (int) $delay }};
            return {
                ...base,
                open: false,
                done: false,
                async init() {
                    await base.init.call(this);
                    this.consider(false);
                },
                remembered() {
                    try { return JSON.parse(localStorage.getItem(storeKey)) || {}; } catch (error) { return {}; }
                },
                remember(state) {
                    try { localStorage.setItem(storeKey, JSON.stringify(state)); } catch (error) {}
                },
                askable(contextual) {
                    if (! this.supported || this.subscribed || this.denied || Notification.permission !== 'default') return false;
                    const state = this.remembered();
                    if (state.never) return false;
                    return contextual || ! state.until || Date.now() > state.until;
                },
                consider(contextual) {
                    if (! this.askable(contextual)) return;
                    setTimeout(() => { this.open = true; }, contextual ? 0 : delay);
                },
                later() {
                    const state = this.remembered();
                    const count = (state.count || 0) + 1;
                    const days = snooze[count - 1];
                    this.remember(days ? { count, until: Date.now() + days * 86400000 } : { count, never: true });
                    this.open = false;
                },
                never() {
                    this.remember({ never: true });
                    this.open = false;
                },
                async accept() {
                    await this.enable();
                    if (this.subscribed) {
                        this.done = true;
                        setTimeout(() => { this.open = false; }, 2500);
                    } else if (! this.denied) {
                        // They closed the browser's prompt without choosing. Treat it like Not now.
                        this.later();
                    }
                },
            };
        })()"
        x-on:ask-notifications.window="consider(true)"
        x-show="open" x-cloak
        {{ $attributes->merge(['class' => 'fixed inset-x-4 bottom-4 z-[70] mx-auto max-w-md rounded-xl border border-gray-200 bg-white p-4 shadow-2xl sm:inset-x-auto sm:right-6 sm:bottom-6 sm:mx-0']) }}
        role="dialog" aria-live="polite" aria-labelledby="foundation-push-ask-title">
        <div x-show="!done && !denied">
            <h2 id="foundation-push-ask-title" class="text-sm font-semibold text-gray-900">{{ $title }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ $body }}</p>
            <div class="mt-4 flex flex-wrap items-center gap-2">
                <x-foundation::button type="button" x-on:click="accept()" x-bind:disabled="busy">{{ __('Turn on') }}</x-foundation::button>
                <x-foundation::button type="button" variant="secondary" x-on:click="later()" x-bind:disabled="busy">{{ __('Not now') }}</x-foundation::button>
            </div>
            <button type="button" x-on:click="never()" class="mt-3 text-xs text-gray-500 underline underline-offset-2 hover:text-gray-800">{{ __('Don\'t ask again') }}</button>
        </div>

        <p x-show="done" x-cloak class="text-sm font-medium text-green-800">{{ __('Done. This device will get notifications.') }}</p>

        <div x-show="denied" x-cloak class="space-y-3">
            <p class="text-sm text-gray-700">{{ __('Notifications were not turned on. If you change your mind, allow Notifications for this site in your browser settings.') }}</p>
            <x-foundation::button type="button" variant="secondary" x-on:click="open = false">{{ __('Close') }}</x-foundation::button>
        </div>
    </div>
@endif
