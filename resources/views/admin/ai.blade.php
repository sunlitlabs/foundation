<x-foundation::admin.shell :title="__('AI providers')">
    <x-foundation::unsaved-changes />
    <x-foundation::page class="space-y-5">
        <div>
            <x-foundation::page-header :title="__('AI providers')" :subtitle="__('Which AI :app uses, what it may spend and what it has used. What people send to AI goes to the provider you choose.', ['app' => config('app.name')])" class="!mb-0" />
        </div>

        <x-foundation::flash />

        @unless ($available)
            <x-foundation::card class="p-4 text-sm text-amber-800 sm:p-6">{{ __('The tables for this are not there yet. Run php artisan migrate.') }}</x-foundation::card>
        @else
            @if ($nearCap)
                <div role="alert" class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">{{ __('This month\'s AI spending is at 80% or more of the total limit. When it is reached, AI stops until next month or a higher limit.') }}</div>
            @endif

            <x-foundation::card class="p-4 sm:p-6">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-base font-semibold text-gray-900">{{ __('Provider and model') }}</h2>
                    <x-foundation::badge :tone="$ready ? 'brand' : 'warning'">{{ $ready ? __('Ready') : __('Not set up') }}</x-foundation::badge>
                </div>

                <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.ai.save') }}" class="mt-4 space-y-4" autocomplete="off">
                    @csrf
                    <div>
                        <label for="choice" class="block text-sm font-medium text-gray-700">{{ __('Model in use') }}</label>
                        <select id="choice" name="choice" class="mt-1 block min-h-11 w-full rounded-md border-gray-300 shadow-sm">
                            <option value="">{{ __('None (AI is off)') }}</option>
                            @foreach ($providers as $name => $provider)
                                <optgroup label="{{ $provider['label'] }}">
                                    @foreach ($provider['models'] as $id => $model)
                                        <option value="{{ $name }}|{{ $id }}" @selected(old('choice', $choice) === $name.'|'.$id)>{{ $model['label'] ?? $id }} (${{ $model['input'] }} / ${{ $model['output'] }})</option>
                                    @endforeach
                                    <option value="{{ $name }}|" @selected(old('choice', $choice) === $name.'|')>{{ __('Another :provider model', ['provider' => $provider['label']]) }}</option>
                                </optgroup>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">{{ __('Prices are USD per million tokens, input / output.') }}</p>
                    </div>

                    <div>
                        <label for="other_model" class="block text-sm font-medium text-gray-700">{{ __('Other model ID') }}</label>
                        <x-foundation::input id="other_model" name="other_model" :value="old('other_model', $otherModel)" class="mt-1 block w-full" autocapitalize="off" spellcheck="false" />
                        <p class="mt-1 text-xs text-gray-500">{{ __('Only with "Another model". It must read images and PDFs and return structured output.') }}</p>
                        @error('other_model') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach (['input_price' => [__('Input price'), 'input'], 'output_price' => [__('Output price'), 'output']] as $field => [$label, $part])
                            <div>
                                <label for="{{ $field }}" class="block text-sm font-medium text-gray-700">{{ $label }}</label>
                                <x-foundation::input :id="$field" :name="$field" type="number" step="any" min="0" inputmode="decimal" :value="old($field, $price[$part] ?? null)" class="mt-1 block w-full" />
                                @error($field) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                    <p class="!mt-1 text-xs text-gray-500">{{ __('USD per million tokens. Needed for another model; leave empty to use a listed model\'s price.') }}</p>

                    @foreach ($providers as $name => $provider)
                        <div>
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <label for="key-{{ $name }}" class="block text-sm font-medium text-gray-700">{{ __(':provider API key', ['provider' => $provider['label']]) }}</label>
                                <span class="text-xs text-gray-500">{{ $provider['hasKey'] ? __('Saved here') : __('Not set') }}</span>
                            </div>
                            <x-foundation::input id="key-{{ $name }}" name="keys[{{ $name }}]" type="password" autocomplete="new-password" :placeholder="$provider['hasKey'] ? __('•••••••• (leave empty to keep it)') : ''" class="mt-1 block w-full" />
                        </div>
                    @endforeach

                    <div class="pt-1">
                        <x-foundation::button>{{ __('Save') }}</x-foundation::button>
                    </div>
                </form>

                @if ($ready || collect($providers)->contains('hasKey', true))
                <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-gray-100 pt-3">
                    @if ($ready)
                        <form method="POST" action="{{ route('foundation.admin.ai.test') }}">
                            @csrf
                            <x-foundation::button variant="secondary" type="submit">{{ __('Test connection') }}</x-foundation::button>
                        </form>
                    @endif
                    @foreach ($providers as $name => $provider)
                        @if ($provider['hasKey'])
                            <form method="POST" action="{{ route('foundation.admin.ai.forget', $name) }}" data-foundation-confirm="{{ __('Remove the :provider key?', ['provider' => $provider['label']]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="min-h-11 text-sm text-gray-500 underline hover:text-gray-800">{{ __('Remove the :provider key', ['provider' => $provider['label']]) }}</button>
                            </form>
                        @endif
                    @endforeach
                </div>
                @endif
            </x-foundation::card>

            <x-foundation::card class="p-4 sm:p-6" id="limits">
                <h2 class="text-base font-semibold text-gray-900">{{ __('Limits') }}</h2>
                <p class="mt-0.5 text-sm text-gray-600">
                    {{ __('Monthly limits run per calendar month (UTC). Empty means no limit.') }}
                    @if ($limits['total_cost'] === null && $limits['person_cost'] === null && $limits['person_requests'] === null && $limits['tenant_cost'] === null && $limits['tenant_requests'] === null)
                        <span class="font-medium text-amber-800">{{ __('No monthly limit is set, so spending is not capped.') }}</span>
                    @endif
                </p>

                <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.ai.limits') }}" class="mt-4 space-y-4">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ([
                            'total_cost' => __('Whole app: USD a month'),
                            'person_cost' => __('Each person: USD a month'),
                            'person_requests' => __('Each person: requests a month'),
                            'tenant_cost' => __('Each group: USD a month'),
                            'tenant_requests' => __('Each group: requests a month'),
                            'person_per_minute' => __('Each person: requests a minute'),
                            'total_per_minute' => __('Whole app: requests a minute'),
                            'max_file_mb' => __('Largest file (MB)'),
                            'max_request_mb' => __('Largest request (MB of files)'),
                        ] as $field => $label)
                            <div>
                                <label for="{{ $field }}" class="block text-sm font-medium text-gray-700">{{ $label }}</label>
                                <x-foundation::input :id="$field" :name="$field" type="number" min="0" :step="str_ends_with($field, '_cost') || str_ends_with($field, '_mb') ? 'any' : '1'" inputmode="decimal" :value="old($field, $limits[$field])" class="mt-1 block w-full" />
                                @error($field) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                    <p class="text-xs text-gray-500">{{ __('Costs are estimates from the prices above; the provider\'s bill is what counts. An empty size or per-minute box goes back to its default.') }}</p>
                    <x-foundation::button>{{ __('Save limits') }}</x-foundation::button>
                </form>
            </x-foundation::card>

            @foreach ($months as $month)
                <x-foundation::card class="p-4 sm:p-6">
                    <h2 class="text-base font-semibold text-gray-900">{{ $loop->first ? __('This month') : __('Last month') }} · {{ $month['label'] }}</h2>
                    <p class="mt-0.5 text-sm text-gray-600">{{ trans_choice(':count request|:count requests', $month['requests']) }} · {{ __('about $:cost', ['cost' => number_format($month['cost'], 2)]) }}</p>

                    @foreach (['people' => __('By person'), 'tenants' => __('By group')] as $list => $heading)
                        @if ($month[$list] !== [])
                            <h3 class="mt-4 text-sm font-semibold text-gray-700">{{ $heading }}</h3>
                            <ul class="mt-1 divide-y divide-gray-100 text-sm">
                                @foreach ($month[$list] as $row)
                                    <li class="flex items-baseline justify-between gap-3 py-2">
                                        <span class="min-w-0 break-words text-gray-900">{{ $row['name'] }}</span>
                                        <span class="shrink-0 text-gray-600">{{ $row['requests'] }} · ${{ number_format($row['cost'], 2) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endforeach
                </x-foundation::card>
            @endforeach
        @endunless
    </x-foundation::page>
</x-foundation::admin.shell>
