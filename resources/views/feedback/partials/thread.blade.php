{{--
    The conversation: replies, the team's notes (team view only) and the timeline.
    $ticket, $messages (loaded with author and attachments), $viewer, $staff (the team's view).
--}}
@php($feedback = app(\Sunlit\Foundation\Feedback\Feedback::class))
<ol class="space-y-4">
    @foreach ($messages as $message)
        @if ($message->kind === \Sunlit\Foundation\Feedback\Models\Message::EVENT)
            @continue(! $staff && ! \Sunlit\Foundation\Feedback\Timeline::visibleToPerson($message))
            <li class="flex items-center gap-3 text-xs text-gray-500" wire:key="m{{ $message->id }}">
                <span class="h-px flex-1 bg-gray-200"></span>
                <span class="text-center">{{ \Sunlit\Foundation\Feedback\Timeline::describe($message) }} · <time datetime="{{ $message->created_at->toIso8601String() }}" title="{{ $message->created_at->toDayDateTimeString() }}">{{ $message->created_at->diffForHumans() }}</time></span>
                <span class="h-px flex-1 bg-gray-200"></span>
            </li>
        @else
            @php($isNote = $message->kind === \Sunlit\Foundation\Feedback\Models\Message::NOTE)
            @php($mine = $viewer instanceof \Illuminate\Database\Eloquent\Model && (string) $viewer->getKey() === (string) $message->user_id)
            <li id="message-{{ $message->id }}" @class([
                'rounded-xl border px-4 py-3 text-sm',
                'border-amber-200 bg-amber-50' => $isNote,
                'border-indigo-100 bg-indigo-50/50' => ! $isNote && $message->is_staff,
                'border-gray-200 bg-white' => ! $isNote && ! $message->is_staff,
            ])>
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-500">
                    <span class="font-medium text-gray-900">{{ $message->author?->name ?? __('Someone') }}</span>
                    @if ($isNote)
                        <span class="rounded bg-amber-200 px-1.5 py-0.5 font-medium text-amber-900">{{ __('Note for the team') }}</span>
                    @elseif ($message->is_staff)
                        <span class="rounded bg-indigo-100 px-1.5 py-0.5 font-medium text-indigo-800">{{ __('Team') }}</span>
                    @endif
                    <time datetime="{{ $message->created_at->toIso8601String() }}" title="{{ $message->created_at->toDayDateTimeString() }}">{{ $message->created_at->diffForHumans() }}</time>
                    @if ($message->edited_at)
                        <span title="{{ $message->edited_at->toDayDateTimeString() }}">· {{ __('edited') }}</span>
                    @endif
                    @if ($message->trashed())
                        <span class="rounded bg-red-100 px-1.5 py-0.5 font-medium text-red-800">{{ __('Deleted') }}</span>
                    @endif
                </div>

                @if ($message->body)
                    <x-foundation::ticket-text :text="$message->body" class="mt-1.5 text-gray-800 {{ $message->trashed() ? 'opacity-60' : '' }}" />
                @endif
                @include('foundation::feedback.partials.attachments', ['attachments' => $message->attachments])

                @if ($staff && $message->relationLoaded('revisions') && $message->revisions->isNotEmpty())
                    <details class="mt-2 text-xs text-gray-500">
                        <summary class="cursor-pointer">{{ __('What it said before') }}</summary>
                        @foreach ($message->revisions as $revision)
                            <x-foundation::ticket-text :text="$revision->before['body'] ?? ''" class="mt-1 rounded bg-white/70 p-2" />
                        @endforeach
                    </details>
                @endif

                @if (! $message->trashed() && ($mine || ($staff && $feedback->isStaff($viewer, 'tickets.manage'))))
                    <div class="mt-2 flex flex-wrap items-center gap-x-4 text-xs">
                        <details class="group">
                            <summary class="inline-flex min-h-8 cursor-pointer list-none items-center text-gray-500 hover:text-gray-800">{{ __('Edit') }}</summary>
                            <form x-data x-unsaved method="POST" action="{{ route('foundation.feedback.messages.update', $message) }}" class="mt-2 space-y-2">
                                @csrf @method('PATCH')
                                <textarea name="body" rows="3" maxlength="10000" class="block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ $message->body }}</textarea>
                                <x-foundation::button>{{ __('Save') }}</x-foundation::button>
                            </form>
                        </details>
                        <form method="POST" action="{{ route('foundation.feedback.messages.destroy', $message) }}" onsubmit="return confirm(@js(__('Delete this?')))">
                            @csrf @method('DELETE')
                            <button type="submit" class="inline-flex min-h-8 items-center text-gray-500 hover:text-red-700">{{ __('Delete') }}</button>
                        </form>
                    </div>
                @endif
            </li>
        @endif
    @endforeach
</ol>
