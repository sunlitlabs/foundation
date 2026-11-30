@php
    use Sunlit\Foundation\Doctor\Result;

    $rank = fn ($r) => match ($r->status) { Result::FAIL => 0, Result::WARN => 1, default => 2 };
    $sorted = collect($checks)->sortBy(fn ($r) => $rank($r))->all();
    $failing = collect($checks)->filter(fn ($r) => $r->status === Result::FAIL)->count();
    $warning = collect($checks)->filter(fn ($r) => $r->status === Result::WARN)->count();
    $problems = $failing + $warning;
    $tone = $failing ? 'red' : ($warning ? 'amber' : 'green');
@endphp
<x-dynamic-component :component="$layout" :title="__('System')">
    <x-foundation::page class="space-y-6">
        <x-foundation::page-header :title="__('System')" :subtitle="__('Settings and checks for the whole install, for system admins only.')" class="!mb-0" />

        {{-- At a glance: is anything wrong, and which build is this? --}}
        <x-foundation::card class="overflow-hidden">
            <div class="flex items-start gap-4 p-5 sm:p-6" data-health="{{ $tone }}">
                <span @class([
                    'grid h-11 w-11 shrink-0 place-items-center rounded-full',
                    'bg-green-100 text-green-700' => $tone === 'green',
                    'bg-amber-100 text-amber-700' => $tone === 'amber',
                    'bg-red-100 text-red-700' => $tone === 'red',
                ])>
                    @if ($problems === 0)
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                    @else
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v5m0 3.5h.01M10.3 3.9 2.5 17.5A2 2 0 0 0 4.2 20.5h15.6a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                    @endif
                </span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-semibold text-gray-900 sm:text-lg">
                        @if ($problems === 0)
                            {{ __('Everything looks healthy') }}
                        @else
                            {{ trans_choice(':count check needs attention|:count checks need attention', $problems) }}
                        @endif
                    </h2>
                    <p class="mt-0.5 text-sm text-gray-600">
                        <span class="font-medium text-gray-800" data-version="{{ $appLabel }}">{{ config('app.name') }} {{ $appLabel }}</span>
                        <span aria-hidden="true">·</span> foundation {{ $foundation }}
                        <span aria-hidden="true">·</span> {{ app()->environment() }}
                    </p>
                </div>
            </div>
            @if ($problems > 0)
                <ul class="divide-y divide-gray-100 border-t border-gray-100 text-sm">
                    @foreach ($sorted as $name => $result)
                        @continue($result->status === Result::OK)
                        <li class="flex gap-3 px-5 py-3 sm:px-6">
                            <span @class(['mt-1.5 h-2 w-2 shrink-0 rounded-full', 'bg-red-500' => $result->status === Result::FAIL, 'bg-amber-500' => $result->status === Result::WARN])></span>
                            <span class="min-w-0">
                                <span class="font-medium text-gray-900">{{ $name }}</span>
                                @if ($result->message)
                                    <span class="block break-words text-gray-600">{{ $result->message }}</span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-foundation::card>

        @if ($links !== [])
            <section aria-labelledby="foundation-manage">
                <h2 id="foundation-manage" class="mb-2 px-1 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Manage') }}</h2>
                <x-foundation::card class="overflow-hidden">
                    <ul class="divide-y divide-gray-100">
                        @foreach ($links as $link)
                            <li>
                                <a href="{{ $link['url'] }}" class="group flex min-h-14 items-center gap-4 px-5 py-3.5 hover:bg-gray-50 focus:bg-gray-50 focus:outline-none sm:px-6">
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-medium text-gray-900">{{ $link['label'] }}</span>
                                        @if ($link['description'])
                                            <span class="block text-sm text-gray-600">{{ $link['description'] }}</span>
                                        @endif
                                    </span>
                                    <svg class="h-5 w-5 shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-gray-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.2 14.8a1 1 0 0 1 0-1.4L10.6 10 7.2 6.6a1 1 0 0 1 1.4-1.4l4.1 4.1a1 1 0 0 1 0 1.4l-4.1 4.1a1 1 0 0 1-1.4 0Z" clip-rule="evenodd"/></svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-foundation::card>
            </section>
        @endif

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
                        @foreach ($sorted as $name => $result)
                            <li class="flex items-start gap-3 px-5 py-3 sm:px-6">
                                <span @class([
                                    'mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full',
                                    'bg-green-100 text-green-700' => $result->status === Result::OK,
                                    'bg-amber-100 text-amber-700' => $result->status === Result::WARN,
                                    'bg-red-100 text-red-700' => $result->status === Result::FAIL,
                                ])>
                                    @if ($result->status === Result::OK)
                                        <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                                    @else
                                        <span class="text-[0.7rem] font-bold leading-none" aria-hidden="true">!</span>
                                    @endif
                                    <span class="sr-only">{{ match ($result->status) { Result::OK => __('ok'), Result::WARN => __('warning'), default => __('failing') } }}</span>
                                </span>
                                <span class="min-w-0 flex-1 sm:flex sm:items-baseline sm:justify-between sm:gap-4">
                                    <span class="block font-medium text-gray-900">{{ $name }}</span>
                                    @if ($result->message)
                                        <span class="block break-words text-gray-500 sm:text-right">{{ $result->message }}</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </x-foundation::card>
                <p class="mt-2 px-1 text-xs text-gray-500">{{ __('The same checks as php artisan foundation:doctor.') }}</p>
            </section>
        </div>
    </x-foundation::page>
</x-dynamic-component>
