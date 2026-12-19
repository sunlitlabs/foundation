<x-dynamic-component :component="$layout" :title="__('Send feedback')">
    <x-foundation::unsaved-changes />
    @php($config = $feedback->type($type))
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.feedback.index') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('Help and feedback') }}
            </a>
            <x-foundation::page-header :title="match ($type) { 'bug' => __('Report a problem'), 'feature' => __('Suggest an idea'), 'support' => __('Ask a question'), default => __('Send :type', ['type' => strtolower($feedback->typeLabel($type))]) }" class="!mb-0" />
        </div>

        <div class="flex flex-wrap gap-2" role="tablist" aria-label="{{ __('What kind?') }}">
            @foreach ($feedback->types() as $key => $other)
                <a href="{{ route('foundation.feedback.create', ['type' => $key]) }}" role="tab" aria-selected="{{ $key === $type ? 'true' : 'false' }}" @class(['inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-gray-900 bg-gray-900 text-white' => $key === $type, 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => $key !== $type])>{{ $feedback->typeLabel($key) }}</a>
            @endforeach
        </div>

        <x-foundation::flash />
        @error('feedback')
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ $message }}</div>
        @enderror

        @if ($type === 'support' && config('foundation.feedback.help_links'))
            <x-foundation::card class="p-4 text-sm sm:p-5">
                <p class="font-medium text-gray-900">{{ __('These might answer it quickly:') }}</p>
                <ul class="mt-1 list-disc pl-5 text-gray-700">
                    @foreach (config('foundation.feedback.help_links') as $link)
                        <li><a href="{{ $link['url'] }}" class="underline">{{ __($link['label']) }}</a></li>
                    @endforeach
                </ul>
            </x-foundation::card>
        @endif

        <x-foundation::card class="p-4 sm:p-6">
            <form x-unsaved method="POST" action="{{ route('foundation.feedback.store') }}" enctype="multipart/form-data" class="space-y-4"
                  x-data="{ context: '', similar: [], timer: null,
                            snap() { try { this.context = JSON.stringify(window.foundationFeedback ? window.foundationFeedback.snapshot() : {}); } catch (e) { this.context = ''; } },
                            look(text) { @if ($type === 'feature') clearTimeout(this.timer); this.timer = setTimeout(() => { if (text.length < 8) { this.similar = []; return; } fetch(@js(route('foundation.feedback.similar')) + '?q=' + encodeURIComponent(text), { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((d) => { this.similar = d; }).catch(() => {}); }, 400); @endif },
                           }"
                  x-on:submit="snap()">
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">
                <input type="hidden" name="route" value="{{ request()->route()?->getName() }}">
                <input type="hidden" name="page_url" value="{{ url()->previous() }}">
                <input type="hidden" name="context" x-model="context">

                <div>
                    <label for="feedback-body" class="block text-sm font-medium text-gray-800">{{ __($config['prompt'] ?? 'What happened?') }}</label>
                    <textarea id="feedback-body" name="body" rows="6" required maxlength="10000" autofocus x-on:input="look($event.target.value)"
                              placeholder="{{ __($config['placeholder'] ?? '') }}" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">{{ old('body') }}</textarea>
                    @error('body') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                @if ($type === 'feature')
                    <div x-show="similar.length" x-cloak class="rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-sm">
                        <p class="font-medium text-indigo-900">{{ __('Someone may have asked for this already. Vote for it instead?') }}</p>
                        <ul class="mt-2 space-y-1">
                            <template x-for="idea in similar" :key="idea.number">
                                <li class="flex items-center justify-between gap-3">
                                    <a :href="idea.url" class="min-w-0 truncate text-indigo-900 underline" x-text="idea.subject"></a>
                                    <span class="shrink-0 text-indigo-700" x-text="idea.votes + ' ' + @js(__('votes'))"></span>
                                </li>
                            </template>
                        </ul>
                    </div>
                @endif

                <details class="group rounded-lg border border-gray-200 px-4 py-2">
                    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between text-sm font-medium text-gray-700">{{ __('Add details (optional)') }} <span aria-hidden="true" class="transition group-open:rotate-90">›</span></summary>
                    <div class="space-y-4 pb-3 pt-1">
                        @if ($config['expected'] ?? false)
                            <div>
                                <label for="feedback-expected" class="block text-sm font-medium text-gray-700">{{ __('What did you expect to happen?') }}</label>
                                <textarea id="feedback-expected" name="expected" rows="2" maxlength="5000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">{{ old('expected') }}</textarea>
                            </div>
                        @endif
                        @if ($type === 'feature')
                            <div>
                                <label for="feedback-subject" class="block text-sm font-medium text-gray-700">{{ __('A short title') }}</label>
                                <x-foundation::input id="feedback-subject" name="subject" maxlength="200" :value="old('subject')" class="mt-1 block w-full" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('Shown on the ideas board. We will write one from your words if you leave it empty.') }}</p>
                            </div>
                        @endif
                        @if ($feedback->categoriesFor($type) !== [])
                            <div>
                                <label for="feedback-category" class="block text-sm font-medium text-gray-700">{{ __('About') }}</label>
                                <select id="feedback-category" name="category" class="mt-1 block min-h-11 w-full rounded-md border-gray-300 shadow-sm">
                                    <option value="">{{ __('Not sure') }}</option>
                                    @foreach ($feedback->categoriesFor($type) as $category)
                                        <option value="{{ $category }}" @selected(old('category') === $category)>{{ __($category) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div>
                            <label for="feedback-files" class="block text-sm font-medium text-gray-700">{{ __('A screenshot or file') }}</label>
                            <input id="feedback-files" type="file" name="files[]" multiple accept="image/*,.pdf,.txt,.log,.csv,.json" class="mt-1 block w-full text-sm text-gray-700 file:mr-3 file:min-h-11 file:rounded-md file:border-0 file:bg-gray-100 file:px-4 file:text-sm file:font-medium">
                            @error('files.*') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                        @if ($config['public'] ?? false)
                            <label class="flex min-h-11 items-start gap-3 text-sm text-gray-700">
                                <input type="hidden" name="is_public" value="0">
                                <input type="checkbox" name="is_public" value="1" class="mt-1 rounded border-gray-300" @checked(old('is_public', config('foundation.feedback.ideas.public_by_default', true)))>
                                <span>{{ __('Show this on the ideas board, so others can vote and comment.') }}</span>
                            </label>
                        @endif
                    </div>
                </details>

                @if ($config['diagnostics'] ?? false)
                    <p class="text-xs text-gray-500">{{ __('We attach the page you came from, your browser and the app version, and any recent errors, so we can find the cause. We never collect what you type into forms.') }}</p>
                @endif

                <x-foundation::button>{{ __('Send') }}</x-foundation::button>
            </form>
        </x-foundation::card>
    </x-foundation::page>
</x-dynamic-component>
