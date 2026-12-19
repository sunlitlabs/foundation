<x-dynamic-component :component="$layout" :title="$name">
    <x-foundation::unsaved-changes />
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin.feedback') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('Feedback') }}
            </a>
            <x-foundation::page-header :title="$name" :subtitle="$detail" class="!mb-0" />
            <p class="mt-1 flex flex-wrap gap-2 text-sm text-gray-600">
                @foreach ($roleLabels as $label) <x-foundation::badge tone="neutral">{{ $label }}</x-foundation::badge> @endforeach
                <span>{{ trans_choice(':count open|:count open', $open->count()) }} · {{ trans_choice(':count done|:count done', $done->count()) }}@if ($rating) · {{ __('rated :n/5 on average', ['n' => $rating]) }}@endif @if ($deleted) · {{ trans_choice(':count deleted|:count deleted', $deleted) }}@endif</span>
            </p>
        </div>

        <x-foundation::flash />

        <x-foundation::card class="space-y-3 p-4 sm:p-6">
            <h2 class="font-semibold text-gray-900">{{ __('Notes') }} <span class="text-xs font-normal text-gray-500">{{ __('Only the team can see these.') }}</span></h2>
            @forelse ($notes as $note)
                <div class="rounded-lg bg-amber-50 p-3 text-sm">
                    <x-foundation::ticket-text :text="$note->body" class="text-gray-800" />
                    <p class="mt-1 flex flex-wrap items-center gap-x-3 text-xs text-gray-500">
                        @if ($note->pinned) <span>📌 {{ __('Pinned') }}</span> @endif
                        <span>{{ $note->author?->name }} · <x-foundation::time :value="$note->created_at" format="relative" /></span>
                        @if ($canNotes)
                            <form method="POST" action="{{ route('foundation.admin.feedback.notes.update', $note) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="pinned" value="{{ $note->pinned ? 0 : 1 }}"><button type="submit" class="min-h-8 underline">{{ $note->pinned ? __('Unpin') : __('Pin') }}</button></form>
                            <form method="POST" action="{{ route('foundation.admin.feedback.notes.destroy', $note) }}" class="inline" onsubmit="return confirm(@js(__('Delete this note?')))">@csrf @method('DELETE')<button type="submit" class="min-h-8 underline">{{ __('Delete') }}</button></form>
                        @endif
                    </p>
                </div>
            @empty
                <p class="text-sm text-gray-500">{{ __('No notes yet.') }}</p>
            @endforelse
            @if ($canNotes)
                <form x-data x-unsaved method="POST" action="{{ $noteAction }}" class="space-y-2">
                    @csrf
                    <textarea name="body" rows="3" required maxlength="5000" aria-label="{{ __('Add a note') }}" class="block w-full rounded-md border-gray-300 text-sm shadow-sm"></textarea>
                    <label class="flex min-h-11 items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="pinned" value="1" class="rounded border-gray-300"> {{ __('Pin to the top') }}</label>
                    <x-foundation::button>{{ __('Add note') }}</x-foundation::button>
                </form>
            @endif
        </x-foundation::card>

        @foreach ([__('Open') => $open, __('Done') => $done] as $heading => $list)
            <section>
                <h2 class="mb-2 px-1 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $heading }}</h2>
                <x-foundation::card class="overflow-hidden">
                    <ul class="divide-y divide-gray-100">
                        @forelse ($list as $ticket)
                            <li><a href="{{ route('foundation.admin.feedback.show', $ticket->number) }}" class="flex min-h-12 items-center gap-3 px-4 py-3 hover:bg-gray-50 sm:px-6">
                                <span class="min-w-0 flex-1"><span class="block truncate font-medium text-gray-900">{{ $ticket->subject }}</span><span class="text-xs text-gray-500">#{{ $ticket->number }} · {{ $ticket->typeLabel() }} · <x-foundation::time :value="$ticket->created_at" format="date" /></span></span>
                                <x-foundation::ticket-status :ticket="$ticket" />
                            </a></li>
                        @empty <li class="px-4 py-6 text-center text-sm text-gray-500">{{ __('None.') }}</li> @endforelse
                    </ul>
                </x-foundation::card>
            </section>
        @endforeach
    </x-foundation::page>
</x-dynamic-component>
