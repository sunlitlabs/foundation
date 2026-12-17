<x-dynamic-component :component="$layout" :title="__('Admin')">
    {{-- The checks run after the page is up (some call other services, like Switchboard); Alpine fills them in. --}}
    <x-foundation::page>
    <div class="space-y-6" x-data="{
        loading: true, failed: false, checks: [], failing: 0, warning: 0,
        get problems() { return this.failing + this.warning },
        get tone() { return this.loading || this.failed ? 'gray' : (this.failing ? 'red' : (this.warning ? 'amber' : 'green')) },
        headline() {
            if (this.loading) return @js(__('Checking…'));
            if (this.failed) return @js(__('The checks could not be run'));
            if (this.problems === 0) return @js(__('Everything looks healthy'));
            return (this.problems === 1 ? @js(trans_choice(':count check needs attention|:count checks need attention', 1, ['count' => '#'])) : @js(trans_choice(':count check needs attention|:count checks need attention', 2, ['count' => '#']))).replace('#', this.problems);
        },
        load() {
            this.loading = true; this.failed = false;
            fetch(@js($checksUrl), { headers: { Accept: 'application/json' } })
                .then((r) => { if (! r.ok) throw new Error(r.status); return r.json(); })
                .then((d) => { this.checks = d.checks; this.failing = d.failing; this.warning = d.warning; })
                .catch(() => { this.failed = true; })
                .finally(() => { this.loading = false; });
        },
    }" @if ($showSystem) x-init="load()" @endif>
        <x-foundation::page-header :title="__('Admin')" :subtitle="$roleLine ?? __('Settings and checks for the whole install.')" class="!mb-0" />

        {{-- At a glance: is anything wrong, and which build is this? --}}
        @if ($showSystem)
        <x-foundation::card class="overflow-hidden">
            <div class="flex items-start gap-4 p-5 sm:p-6" data-health="pending" x-bind:data-health="loading ? 'pending' : tone">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full"
                      x-bind:class="{ 'bg-gray-100 text-gray-500': tone === 'gray', 'bg-green-100 text-green-700': tone === 'green', 'bg-amber-100 text-amber-700': tone === 'amber', 'bg-red-100 text-red-700': tone === 'red' }">
                    <svg x-show="loading" class="h-6 w-6 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                    <svg x-show="! loading && ! failed && problems === 0" x-cloak class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                    <svg x-show="! loading && (failed || problems > 0)" x-cloak class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v5m0 3.5h.01M10.3 3.9 2.5 17.5A2 2 0 0 0 4.2 20.5h15.6a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-semibold text-gray-900 sm:text-lg" aria-live="polite" x-text="headline()">{{ __('Checking…') }}</h2>
                    <p class="mt-0.5 text-sm text-gray-600">
                        <span class="font-medium text-gray-800" data-version="{{ $appLabel }}">{{ config('app.name') }} {{ $appLabel }}</span>
                        <span aria-hidden="true">·</span> foundation {{ $foundation }}
                        <span aria-hidden="true">·</span> {{ app()->environment() }}
                        <button type="button" x-show="failed" x-cloak x-on:click="load()" class="ml-1 font-medium underline">{{ __('Try again') }}</button>
                    </p>
                </div>
            </div>
            <ul x-show="problems > 0" x-cloak class="divide-y divide-gray-100 border-t border-gray-100 text-sm">
                <template x-for="check in checks.filter((c) => c.status !== 'ok')" x-bind:key="check.name">
                    <li class="flex gap-3 px-5 py-3 sm:px-6">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" x-bind:class="check.status === 'fail' ? 'bg-red-500' : 'bg-amber-500'"></span>
                        <span class="min-w-0">
                            <span class="font-medium text-gray-900" x-text="check.name"></span>
                            <span class="block break-words text-gray-600" x-show="check.message" x-text="check.message"></span>
                        </span>
                    </li>
                </template>
            </ul>
        </x-foundation::card>
        @endif

        @foreach ($sections as $section)
            {{-- The menu on the left has these on a wide screen; on a phone it is behind the menu button. --}}
            <section aria-labelledby="foundation-section-{{ $loop->index }}" class="lg:hidden">
                <h2 id="foundation-section-{{ $loop->index }}" class="mb-2 px-1 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $section['label'] }}</h2>
                <x-foundation::card class="overflow-hidden">
                    <ul class="divide-y divide-gray-100">
                        @foreach ($section['items'] as $link)
                            <li>
                                <a href="{{ $link['url'] }}" class="group flex min-h-14 items-center gap-4 px-5 py-3.5 hover:bg-gray-50 focus:bg-gray-50 focus:outline-none sm:px-6">
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-medium text-gray-900">{{ $link['label'] }}</span>
                                        @if ($link['description'])
                                            <span class="block text-sm text-gray-600">{{ $link['description'] }}</span>
                                        @endif
                                    </span>
                                    @if ($link['badge'])
                                        <span class="rounded-full bg-red-600 px-2 py-0.5 text-xs font-semibold text-white tabular-nums">{{ $link['badge'] }}</span>
                                    @endif
                                    <svg class="h-5 w-5 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-gray-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.2 14.8a1 1 0 0 1 0-1.4L10.6 10 7.2 6.6a1 1 0 0 1 1.4-1.4l4.1 4.1a1 1 0 0 1 0 1.4l-4.1 4.1a1 1 0 0 1-1.4 0Z" clip-rule="evenodd"/></svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-foundation::card>
            </section>
        @endforeach

        @if ($showSystem)
        <div class="grid gap-6 lg:grid-cols-2 lg:items-start">
            <section aria-labelledby="foundation-install">
                <h2 id="foundation-install" class="mb-2 px-1 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('This install') }}</h2>
                <x-foundation::card class="p-5 sm:p-6">
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-4 text-sm">
                        <div class="col-span-2">
                            <dt class="text-xs text-gray-500">{{ config('app.name') }}</dt>
                            <dd class="break-all font-medium text-gray-900">
                                {{ $appLabel }}
                                @if ($app['version'] !== null && $app['commit'] !== null)
                                    <span class="font-normal text-gray-500">({{ __('commit :commit', ['commit' => $app['commit']]) }})</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500">sunlitlabs/foundation</dt>
                            <dd class="break-all font-medium text-gray-900">{{ $foundation }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500">{{ __('Accounts') }}</dt>
                            <dd class="font-medium text-gray-900">
                                {{ trans_choice(':count person|:count people', $userCount) }}@if ($adminCount !== null), {{ trans_choice(':count admin|:count admins', $adminCount) }}@endif
                            </dd>
                        </div>
                        @foreach ($facts as $label => $value)
                            <div @class(['col-span-2' => strlen((string) $value) > 24])>
                                <dt class="text-xs text-gray-500">{{ $label }}</dt>
                                <dd class="break-all font-medium text-gray-900">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-foundation::card>
            </section>

            <section aria-labelledby="foundation-checks">
                <h2 id="foundation-checks" class="mb-2 px-1 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Health checks') }}</h2>
                <x-foundation::card class="overflow-hidden">
                    <ul class="divide-y divide-gray-100 text-sm">
                        <li x-show="loading" class="px-5 py-3 text-gray-500 sm:px-6">{{ __('Running the checks…') }}</li>
                        <template x-for="check in checks" x-bind:key="check.name">
                            <li class="flex items-start gap-3 px-5 py-3 sm:px-6">
                                <span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full"
                                      x-bind:class="{ 'bg-green-100 text-green-700': check.status === 'ok', 'bg-amber-100 text-amber-700': check.status === 'warn', 'bg-red-100 text-red-700': check.status === 'fail' }">
                                    <svg x-show="check.status === 'ok'" class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                                    <span x-show="check.status !== 'ok'" class="text-[0.7rem] font-bold leading-none" aria-hidden="true">!</span>
                                    <span class="sr-only" x-text="check.status === 'ok' ? @js(__('ok')) : (check.status === 'warn' ? @js(__('warning')) : @js(__('failing')))"></span>
                                </span>
                                <span class="min-w-0 flex-1 sm:flex sm:items-baseline sm:justify-between sm:gap-4">
                                    <span class="block font-medium text-gray-900" x-text="check.name"></span>
                                    <span class="block break-words text-gray-500 sm:text-right" x-show="check.message" x-text="check.message"></span>
                                </span>
                            </li>
                        </template>
                    </ul>
                </x-foundation::card>
                <p class="mt-2 px-1 text-xs text-gray-500">{{ __('The same checks as php artisan foundation:doctor.') }}</p>
            </section>
        </div>
        @endif

        @if ($showFailedJobs)
            @include('foundation::admin.partials.failed-jobs')
        @endif
    </div>
    </x-foundation::page>
</x-dynamic-component>
