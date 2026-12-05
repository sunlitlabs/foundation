<x-dynamic-component :component="$layout" :title="__('Texting')">
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('System') }}
            </a>
            <x-foundation::page-header :title="__('Texting')" :subtitle="__('Check that texts go out and replies come in for :app.', ['app' => config('app.name')])" class="!mb-0" />
        </div>

        <x-foundation::flash />
        @if (session('texting_error'))
            <div class="flex items-start gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ session('texting_error') }}</div>
        @endif

        <x-foundation::card class="p-4 sm:p-6">
            <h2 class="text-base font-semibold text-gray-900">{{ __('Connection') }}</h2>
            <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                <div>
                    <dt class="text-gray-500">{{ __('Texts are sent through') }}</dt>
                    <dd class="mt-1 font-medium text-gray-900">{{ $driver ?: 'log' }}</dd>
                </div>
                {{-- Asks the text service, which can be slow or down, so it loads after the page. --}}
                <div class="sm:col-span-2" x-data="{
                    state: 'loading', message: '',
                    labels: { ok: @js(__('OK')), warn: @js(__('Check')), fail: @js(__('Not working')), loading: @js(__('Checking…')) },
                    init() {
                        fetch(@js($connectionUrl), { headers: { Accept: 'application/json' } })
                            .then((r) => { if (! r.ok) throw new Error(r.status); return r.json(); })
                            .then((d) => { this.state = d.status; this.message = d.message || ''; })
                            .catch(() => { this.state = 'fail'; this.message = @js(__('The check could not be run.')); });
                    },
                }">
                    <dt class="text-gray-500">{{ __('Status') }}</dt>
                    <dd class="mt-1 flex flex-wrap items-center gap-2" aria-live="polite">
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                              x-bind:class="{ 'bg-green-100 text-green-800': state === 'ok', 'bg-amber-100 text-amber-800': state === 'warn', 'bg-red-100 text-red-800': state === 'fail', 'bg-gray-100 text-gray-600': state === 'loading' }"
                              x-text="labels[state]">{{ __('Checking…') }}</span>
                        <span class="text-gray-700" x-text="message"></span>
                    </dd>
                </div>
                @if ($callback)
                    <div class="sm:col-span-3">
                        <dt class="text-gray-500">{{ __('Replies and changes arrive at') }}</dt>
                        <dd class="mt-1"><code class="break-all rounded-lg bg-gray-100 px-3 py-2 font-mono text-gray-900">{{ $callback }}</code></dd>
                    </div>
                @endif
                <div class="sm:col-span-3">
                    <dt class="text-gray-500">{{ __('Last call from the text service') }}</dt>
                    <dd class="mt-1 text-gray-900">
                        @if ($last)
                            <time datetime="{{ $last['at']->toIso8601String() }}" title="{{ $last['at']->toDayDateTimeString() }}">{{ $last['at']->diffForHumans() }}</time>
                            <span class="text-gray-500">· {{ $last['kind'] === 'text' ? __('a reply') : __('a change to someone\'s consent') }}</span>
                        @else
                            <span class="text-gray-600">{{ __('Nothing has arrived yet. Reply TEST to a test text below to check.') }}</span>
                        @endif
                    </dd>
                </div>
            </dl>
        </x-foundation::card>

        <x-foundation::card class="p-4 sm:p-6">
            <div x-data="{
            phone: @js($phone),
            consent: @js($consent?->status->value ?? 'none'),
            test: @js($test),
            polling: null,
            poll() {
                if (! this.phone || ! this.test || this.test.replied_at) return;
                fetch(@js(route('foundation.admin.texting.status')) + '?phone=' + encodeURIComponent(this.phone), { headers: { Accept: 'application/json' } })
                    .then((response) => response.json())
                    .then((data) => { this.consent = data.consent; this.test = data.test; })
                    .catch(() => {});
            },
        }" x-init="polling = setInterval(() => poll(), 3000)">
            <h2 class="text-base font-semibold text-gray-900">{{ __('Try it with a number') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('Use a number whose owner has agreed to be texted, usually your own. Nobody is texted without agreeing first, exactly as for everyone else.') }}</p>

            <form method="GET" action="{{ route('foundation.admin.texting') }}" class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-end">
                <div class="flex-1">
                    <label for="foundation-texting-phone" class="block text-sm font-medium text-gray-700">{{ __('Mobile number') }}</label>
                    <x-foundation::input id="foundation-texting-phone" type="tel" name="phone" :value="$phone" placeholder="555 123 4567" autocomplete="tel" class="mt-1 block w-full" />
                    @error('phone')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <x-foundation::button type="submit" variant="secondary">{{ __('Check this number') }}</x-foundation::button>
            </form>

            @if ($phone)
                <ol class="mt-6 space-y-5 text-sm">
                    <li class="flex gap-3">
                        <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-gray-100 text-xs font-semibold text-gray-700">1</span>
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-gray-900">{{ __('The number agrees to texts') }}</p>
                            <p class="mt-1 text-gray-600">
                                @if ($consent?->isConfirmed())
                                    <x-foundation::badge tone="brand">{{ __('Agreed') }}</x-foundation::badge>
                                    {{ __('confirmed :date', ['date' => $consent->confirmed_at?->toFormattedDateString()]) }}
                                @elseif ($consent?->isPending())
                                    <x-foundation::badge tone="warning">{{ __('Waiting for YES') }}</x-foundation::badge>
                                    {{ __('Ask the owner to reply YES to the text, or tap its link.') }}
                                @elseif ($restart)
                                    <x-foundation::badge tone="neutral">{{ __('Replied STOP') }}</x-foundation::badge>
                                    {{ $restart }}
                                @elseif ($consent?->isOptedOut())
                                    <x-foundation::badge tone="neutral">{{ __('Opted out') }}</x-foundation::badge>
                                @else
                                    <x-foundation::badge tone="neutral">{{ __('Not asked yet') }}</x-foundation::badge>
                                @endif
                            </p>
                            @unless ($consent?->isConfirmed() || $restart || $consent?->isOptedOut())
                                <form method="POST" action="{{ route('foundation.admin.texting.ask') }}" class="mt-3">
                                    @csrf
                                    <input type="hidden" name="phone" value="{{ $phone }}">
                                    <x-foundation::button type="submit" variant="secondary">{{ $consent?->isPending() ? __('Send the request again') : __('Send the request to agree') }}</x-foundation::button>
                                </form>
                            @endunless
                        </div>
                    </li>

                    <li class="flex gap-3">
                        <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-gray-100 text-xs font-semibold text-gray-700">2</span>
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-gray-900">{{ __('A text goes out') }}</p>
                            @if ($consent?->isConfirmed())
                                <form method="POST" action="{{ route('foundation.admin.texting.send') }}" class="mt-2">
                                    @csrf
                                    <input type="hidden" name="phone" value="{{ $phone }}">
                                    <x-foundation::button type="submit">{{ __('Send a test text') }}</x-foundation::button>
                                </form>
                            @else
                                <p class="mt-1 text-gray-500">{{ __('Available once the number has agreed.') }}</p>
                            @endif
                        </div>
                    </li>

                    <li class="flex gap-3">
                        <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-gray-100 text-xs font-semibold text-gray-700">3</span>
                        <div class="min-w-0 flex-1" aria-live="polite">
                            <p class="font-medium text-gray-900">{{ __('A reply comes back') }}</p>
                            <p class="mt-1 text-gray-600" x-show="! test">{{ __('Send the test text, then reply TEST to it.') }}</p>
                            <p class="mt-1 text-gray-600" x-show="test && ! test.replied_at" x-cloak>
                                <x-foundation::badge tone="warning">{{ __('Waiting') }}</x-foundation::badge>
                                {{ __('Reply TEST to the text. This page updates by itself.') }}
                            </p>
                            <p class="mt-1 text-gray-900" x-show="test && test.replied_at" x-cloak>
                                <x-foundation::badge tone="brand">{{ __('Working') }}</x-foundation::badge>
                                {{ __('The reply arrived, so texting works both ways.') }}
                            </p>
                        </div>
                    </li>
                </ol>
            @endif
            </div>
        </x-foundation::card>
    </x-foundation::page>
</x-dynamic-component>
