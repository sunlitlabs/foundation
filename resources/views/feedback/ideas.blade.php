<x-dynamic-component :component="$layout" :title="__('Ideas')">
    <x-foundation::page class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <a href="{{ route('foundation.feedback.index') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                    {{ __('Help and feedback') }}
                </a>
                <x-foundation::page-header :title="__('Ideas')" :subtitle="__('What people have asked for. Vote for what you want most.')" class="!mb-0" />
            </div>
            <a href="{{ route('foundation.feedback.create', ['type' => 'feature']) }}" class="inline-flex min-h-11 items-center rounded-md bg-gray-900 px-4 text-sm font-semibold text-white hover:bg-gray-700">{{ __('Suggest an idea') }}</a>
        </div>

        <form method="GET" action="{{ route('foundation.feedback.ideas') }}" role="search" class="flex flex-wrap gap-2">
            <input type="hidden" name="show" value="{{ $show }}">
            <label for="ideas-search" class="sr-only">{{ __('Search ideas') }}</label>
            <x-foundation::input id="ideas-search" type="search" name="q" :value="$search" :placeholder="__('Search ideas')" class="block min-w-0 flex-1" />
            <label for="ideas-sort" class="sr-only">{{ __('Sort') }}</label>
            <select id="ideas-sort" name="sort" data-foundation-submit-on-change class="min-h-11 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="top" @selected($sort === 'top')>{{ __('Most votes') }}</option>
                <option value="new" @selected($sort === 'new')>{{ __('Newest') }}</option>
            </select>
        </form>

        <div class="flex gap-2 overflow-x-auto border-b border-gray-200 text-sm" style="overflow-y:hidden;scrollbar-width:none" role="tablist">
            @foreach (['open' => __('Open'), 'planned' => __('Planned'), 'shipped' => __('Shipped'), 'all' => __('All')] as $key => $label)
                <a href="{{ route('foundation.feedback.ideas', array_filter(['show' => $key, 'q' => $search, 'sort' => $sort])) }}" role="tab" aria-selected="{{ $show === $key ? 'true' : 'false' }}" @class(['inline-flex min-h-11 shrink-0 items-center border-b-2 px-3 font-medium', 'border-gray-900 text-gray-900' => $show === $key, 'border-transparent text-gray-500 hover:text-gray-800' => $show !== $key])>{{ $label }}@if (isset($counts[$key])) <span class="ml-1.5 text-gray-400">{{ $counts[$key] }}</span>@endif</a>
            @endforeach
        </div>

        <x-foundation::card class="overflow-hidden">
            <ul class="divide-y divide-gray-100">
                @forelse ($ideas as $idea)
                    @php($did = in_array($idea->id, $voted, true))
                    <li class="flex items-start gap-3 px-4 py-4 sm:px-6">
                        <form method="POST" action="{{ route('foundation.feedback.vote', $idea->number) }}" class="shrink-0">
                            @csrf
                            <input type="hidden" name="vote" value="{{ $did ? 0 : 1 }}">
                            <button type="submit" aria-pressed="{{ $did ? 'true' : 'false' }}" @class(['flex min-h-14 w-14 flex-col items-center justify-center rounded-lg border text-sm font-semibold', 'border-indigo-600 bg-indigo-600 text-white' => $did, 'border-gray-300 bg-white text-gray-800 hover:bg-gray-50' => ! $did])>
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 4.5 3.5 12h4v3.5h5V12h4L10 4.5Z"/></svg>
                                <span>{{ $idea->votes_count }}</span>
                                <span class="sr-only">{{ $did ? __('Take back my vote') : __('Vote for this') }}</span>
                            </button>
                        </form>
                        <a href="{{ route('foundation.feedback.show', $idea->number) }}" class="group min-w-0 flex-1 focus:outline-none">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="font-medium text-gray-900 group-hover:underline group-focus:underline">{{ $idea->subject }}</span>
                                <x-foundation::ticket-status :ticket="$idea" />
                            </span>
                            <span class="mt-0.5 line-clamp-2 block text-sm text-gray-600">{{ \Illuminate\Support\Str::limit($idea->body, 180) }}</span>
                            <span class="mt-1 block text-xs text-gray-500">{{ trans_choice(':count comment|:count comments', $idea->replies_count) }} · <x-foundation::time :value="$idea->created_at" format="relative" /></span>
                        </a>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-gray-500">
                        {{ $search !== '' ? __('No ideas match that.') : __('Nothing here yet. Be the first to suggest something.') }}
                    </li>
                @endforelse
            </ul>
        </x-foundation::card>

        {{ $ideas->links() }}
    </x-foundation::page>
</x-dynamic-component>
