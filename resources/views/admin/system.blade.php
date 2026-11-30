<x-dynamic-component :component="$layout" :title="__('System')">
    <div class="py-12">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <div>
                <h1 class="text-xl font-semibold leading-tight text-gray-800">{{ __('System') }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ __('Settings and checks for the whole install, for system admins only.') }}</p>
            </div>

            <section @class(['card' => $layout === 'foundation::layout', 'bg-white p-4 shadow sm:rounded-lg sm:p-8'])>
                <h2 class="text-lg font-medium text-gray-900">{{ __('Manage') }}</h2>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($links as $link)
                        <li>
                            <a href="{{ $link['url'] }}" class="block h-full rounded-lg border border-gray-200 p-4 hover:border-gray-300 hover:bg-gray-50">
                                <span class="block font-medium text-gray-900">{{ $link['label'] }}</span>
                                @if ($link['description'])
                                    <span class="mt-1 block text-sm text-gray-600">{{ $link['description'] }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section @class(['card' => $layout === 'foundation::layout', 'bg-white p-4 shadow sm:rounded-lg sm:p-8'])>
                <h2 class="text-lg font-medium text-gray-900">{{ __('Version') }}</h2>
                <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[max-content_1fr]">
                    <dt class="text-gray-500">{{ config('app.name') }}</dt>
                    <dd class="break-all font-medium text-gray-900" data-version="{{ $appLabel }}">
                        {{ $appLabel }}
                        @if ($app['version'] !== null && $app['commit'] !== null)
                            <span class="font-normal text-gray-500">({{ __('commit :commit', ['commit' => $app['commit']]) }})</span>
                        @endif
                    </dd>
                    <dt class="text-gray-500">sunlitlabs/foundation</dt>
                    <dd class="break-all font-medium text-gray-900">{{ $foundation }}</dd>
                    @foreach ($facts as $label => $value)
                        <dt class="text-gray-500">{{ $label }}</dt>
                        <dd class="break-all text-gray-900">{{ $value }}</dd>
                    @endforeach
                    <dt class="text-gray-500">{{ __('Accounts') }}</dt>
                    <dd class="text-gray-900">
                        {{ trans_choice(':count person|:count people', $userCount) }}@if ($adminCount !== null), {{ trans_choice(':count system admin|:count system admins', $adminCount) }}@endif
                    </dd>
                </dl>
            </section>

            <section @class(['card' => $layout === 'foundation::layout', 'bg-white p-4 shadow sm:rounded-lg sm:p-8'])>
                <h2 class="text-lg font-medium text-gray-900">{{ __('Health checks') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('The same checks as php artisan foundation:doctor.') }}</p>
                <ul class="mt-4 divide-y divide-gray-100 text-sm">
                    @foreach ($checks as $name => $result)
                        <li class="flex flex-wrap items-baseline gap-x-3 gap-y-1 py-2">
                            <span @class([
                                'inline-flex w-14 shrink-0 justify-center rounded px-1.5 py-0.5 text-xs font-semibold uppercase',
                                'bg-green-50 text-green-700' => $result->status === \Sunlit\Foundation\Doctor\Result::OK,
                                'bg-amber-50 text-amber-800' => $result->status === \Sunlit\Foundation\Doctor\Result::WARN,
                                'bg-red-50 text-red-700' => $result->status === \Sunlit\Foundation\Doctor\Result::FAIL,
                            ])>{{ match ($result->status) { \Sunlit\Foundation\Doctor\Result::OK => __('ok'), \Sunlit\Foundation\Doctor\Result::WARN => __('warn'), default => __('fail') } }}</span>
                            <span class="font-medium text-gray-900">{{ $name }}</span>
                            @if ($result->message)
                                <span class="min-w-0 basis-full break-words text-gray-600 sm:basis-auto">{{ $result->message }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    </div>
</x-dynamic-component>
