<x-dynamic-component :component="$layout" :title="__('Feedback')">
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('Admin') }}
            </a>
            <x-foundation::page-header :title="__('Feedback')" :subtitle="$oldest ? __('Longest wait: :ago.', ['ago' => \Illuminate\Support\Carbon::parse($oldest)->diffForHumans(null, true)]) : __('Nothing is waiting for an answer.')" class="!mb-0" />
        </div>

        <x-foundation::flash />
        @error('feedback') <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ $message }}</div> @enderror

        <div class="flex gap-1 overflow-x-auto border-b border-gray-200 text-sm" style="overflow-y:hidden;scrollbar-width:none" role="tablist">
            @foreach ($views as $key => $definition)
                <a href="{{ route('foundation.admin.feedback', array_merge($filters, ['view' => $key])) }}" role="tab" aria-selected="{{ $view === $key ? 'true' : 'false' }}" @class(['inline-flex min-h-11 shrink-0 items-center border-b-2 px-3 font-medium', 'border-gray-900 text-gray-900' => $view === $key, 'border-transparent text-gray-500 hover:text-gray-800' => $view !== $key])>{{ $definition['label'] }}<span class="ml-1.5 text-gray-400">{{ $counts[$key] }}</span></a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('foundation.admin.feedback') }}" role="search" class="flex flex-wrap gap-2">
            <input type="hidden" name="view" value="{{ $view }}">
            <x-foundation::input type="search" name="q" :value="$filters['q'] ?? ''" :placeholder="__('Search subject, words or #number')" aria-label="{{ __('Search') }}" class="block min-w-0 flex-1" />
            <select name="type" aria-label="{{ __('Kind') }}" data-foundation-submit-on-change class="min-h-11 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('All kinds') }}</option>
                @foreach ($feedback->types() as $key => $type)
                    <option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $feedback->typePlural($key) }}</option>
                @endforeach
            </select>
            <select name="priority" aria-label="{{ __('Priority') }}" data-foundation-submit-on-change class="min-h-11 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('Any priority') }}</option>
                @foreach ($feedback->priorities() as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['priority'] ?? '') === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
            <select name="sort" aria-label="{{ __('Sort') }}" data-foundation-submit-on-change class="min-h-11 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ $view === 'needs' ? __('Waiting longest') : __('Latest activity') }}</option>
                <option value="priority" @selected(($filters['sort'] ?? '') === 'priority')>{{ __('Priority') }}</option>
                <option value="new" @selected(($filters['sort'] ?? '') === 'new')>{{ __('Newest') }}</option>
                <option value="votes" @selected(($filters['sort'] ?? '') === 'votes')>{{ __('Most votes') }}</option>
            </select>
            @if ($canManage)
                <a href="{{ route('foundation.admin.feedback.export', array_merge($filters, ['view' => $view])) }}" class="inline-flex min-h-11 items-center rounded-md border border-gray-300 bg-white px-3 text-sm text-gray-700 hover:bg-gray-50">{{ __('Export') }}</a>
                <a href="{{ route('foundation.admin.feedback.canned') }}" class="inline-flex min-h-11 items-center rounded-md border border-gray-300 bg-white px-3 text-sm text-gray-700 hover:bg-gray-50">{{ __('Saved replies') }}</a>
            @endif
        </form>

        <form method="POST" action="{{ route('foundation.admin.feedback.bulk') }}" x-data="{ picked: 0 }">
            @csrf
            <x-foundation::card class="overflow-hidden">
                @if ($canReply)
                    <div x-show="picked > 0" x-cloak class="flex flex-wrap items-center gap-2 border-b border-gray-100 bg-gray-50 px-4 py-2 text-sm">
                        <span x-text="picked + ' ' + @js(__('selected'))"></span>
                        <select name="action" aria-label="{{ __('Action') }}" class="min-h-11 rounded-md border-gray-300 text-sm shadow-sm">
                            <option value="assign_me">{{ __('Assign to me') }}</option>
                            <option value="unassign">{{ __('Unassign') }}</option>
                            @foreach (collect($feedback->types())->flatMap(fn ($t) => $t['statuses'])->unique() as $status)
                                <option value="status:{{ $status }}">{{ __('Set status: :s', ['s' => $feedback->statusLabel($status)]) }}</option>
                            @endforeach
                            @if ($canManage)
                                @foreach ($feedback->priorities() as $key => $label)
                                    <option value="priority:{{ $key }}">{{ __('Set priority: :p', ['p' => __($label)]) }}</option>
                                @endforeach
                                <option value="{{ $view === 'trash' ? 'restore' : 'delete' }}">{{ $view === 'trash' ? __('Restore') : __('Delete') }}</option>
                            @endif
                        </select>
                        <x-foundation::button variant="secondary" type="submit">{{ __('Apply') }}</x-foundation::button>
                    </div>
                @endif
                <ul class="divide-y divide-gray-100">
                    @forelse ($tickets as $ticket)
                        <li class="flex items-center gap-2 px-3 py-3 hover:bg-gray-50 sm:px-4">
                            @if ($canReply)
                                <input type="checkbox" name="ids[]" value="{{ $ticket->number }}" aria-label="{{ __('Select #:n', ['n' => $ticket->number]) }}" class="h-5 w-5 shrink-0 rounded border-gray-300" x-on:change="picked += $event.target.checked ? 1 : -1">
                            @endif
                            <a href="{{ route('foundation.admin.feedback.show', $ticket->number) }}" class="flex min-h-12 min-w-0 flex-1 items-center gap-3 focus:outline-none">
                                <span class="min-w-0 flex-1">
                                    <span class="flex flex-wrap items-center gap-x-2">
                                        <span class="truncate font-medium text-gray-900">{{ $ticket->subject }}</span>
                                        @if (in_array($ticket->priority, ['high', 'urgent'], true))
                                            <span class="rounded bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-800">{{ $feedback->priorityLabel($ticket->priority) }}</span>
                                        @endif
                                    </span>
                                    <span class="block truncate text-xs text-gray-500">#{{ $ticket->number }} · {{ $ticket->typeLabel() }} · {{ $ticket->submitter?->name ?? __('Someone') }} · <x-foundation::time :value="$ticket->last_user_activity_at ?? $ticket->created_at" format="relative" />@if ($ticket->assignee) · {{ $ticket->assignee->name }}@endif @if ($ticket->type === 'feature') · {{ trans_choice(':count vote|:count votes', $ticket->votes_count) }}@endif</span>
                                </span>
                                <x-foundation::ticket-status :ticket="$ticket" />
                            </a>
                        </li>
                    @empty
                        <li class="px-4 py-10 text-center text-sm text-gray-500">{{ __('Nothing here.') }}</li>
                    @endforelse
                </ul>
            </x-foundation::card>
        </form>

        {{ $tickets->links() }}
    </x-foundation::page>
</x-dynamic-component>
