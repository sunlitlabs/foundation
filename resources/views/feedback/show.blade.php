<x-dynamic-component :component="$layout" :title="$ticket->subject">
    <x-foundation::unsaved-changes />
    <x-foundation::page class="space-y-5">
        <div>
            @if ($isAuthor)
                <a href="{{ route('foundation.feedback.index') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                    {{ __('Help and feedback') }}
                </a>
            @else
                <a href="{{ route('foundation.feedback.ideas') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                    {{ __('Ideas') }}
                </a>
            @endif
            <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-500">
                <span>#{{ $ticket->number }} · {{ $ticket->typeLabel() }}</span>
                <x-foundation::ticket-status :ticket="$ticket" />
                @if ($ticket->trashed())
                    <span class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-800">{{ __('Deleted') }}</span>
                @endif
            </div>
            <h1 class="mt-1 text-xl font-semibold text-gray-900 sm:text-2xl">{{ $ticket->subject }}</h1>
            @if (! $isAuthor && $ticket->submitter)
                <p class="mt-0.5 text-sm text-gray-500">{{ __('Suggested by :name', ['name' => $ticket->submitter->name]) }} · {{ $ticket->created_at->diffForHumans() }}</p>
            @endif
        </div>

        <x-foundation::flash />
        @error('feedback')
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ $message }}</div>
        @enderror

        {{-- What was said, and a way to vote. --}}
        <x-foundation::card class="p-4 sm:p-6">
            <div class="flex items-start gap-4">
                @if ($onBoard && config('foundation.feedback.ideas.voting', true))
                    <form method="POST" action="{{ route('foundation.feedback.vote', $ticket->number) }}" class="shrink-0">
                        @csrf
                        <input type="hidden" name="vote" value="{{ $voted ? 0 : 1 }}">
                        <button type="submit" aria-pressed="{{ $voted ? 'true' : 'false' }}" @class(['flex min-h-14 w-14 flex-col items-center justify-center rounded-lg border text-sm font-semibold', 'border-indigo-600 bg-indigo-600 text-white' => $voted, 'border-gray-300 bg-white text-gray-800 hover:bg-gray-50' => ! $voted])>
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 4.5 3.5 12h4v3.5h5V12h4L10 4.5Z"/></svg>
                            <span>{{ $ticket->votes_count }}</span>
                            <span class="sr-only">{{ $voted ? __('Take back my vote') : __('Vote for this') }}</span>
                        </button>
                    </form>
                @endif
                <div class="min-w-0 flex-1">
                    <x-foundation::ticket-text :text="$ticket->body" class="text-gray-800" />
                    @if ($ticket->expected)
                        <p class="mt-3 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Expected') }}</p>
                        <x-foundation::ticket-text :text="$ticket->expected" class="text-gray-800" />
                    @endif
                    @include('foundation::feedback.partials.attachments', ['attachments' => $ticket->attachments])
                    @if ($ticket->edited_at)
                        <p class="mt-2 text-xs text-gray-500" title="{{ $ticket->edited_at->toDayDateTimeString() }}">{{ __('edited :when', ['when' => $ticket->edited_at->diffForHumans()]) }}</p>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-x-4 text-sm">
                        @if ($onBoard)
                            <form method="POST" action="{{ route('foundation.feedback.watch', $ticket->number) }}">
                                @csrf
                                <button type="submit" class="inline-flex min-h-11 items-center text-gray-600 underline hover:text-gray-900">{{ $watching ? __('Stop following') : __('Follow updates') }}</button>
                            </form>
                        @endif
                        @if ($isAuthor && ! $ticket->trashed())
                            <details class="group">
                                <summary class="inline-flex min-h-11 cursor-pointer list-none items-center text-gray-600 underline hover:text-gray-900">{{ __('Edit') }}</summary>
                                <form x-data x-unsaved method="POST" action="{{ route('foundation.feedback.update', $ticket->number) }}" class="mt-2 space-y-3 rounded-lg bg-gray-50 p-4">
                                    @csrf @method('PATCH')
                                    <div>
                                        <label for="edit-subject" class="block text-sm font-medium text-gray-700">{{ __('Title') }}</label>
                                        <x-foundation::input id="edit-subject" name="subject" :value="$ticket->subject" maxlength="200" required class="mt-1 block w-full" />
                                    </div>
                                    <div>
                                        <label for="edit-body" class="block text-sm font-medium text-gray-700">{{ __('Details') }}</label>
                                        <textarea id="edit-body" name="body" rows="5" maxlength="10000" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">{{ $ticket->body }}</textarea>
                                    </div>
                                    <x-foundation::button>{{ __('Save') }}</x-foundation::button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('foundation.feedback.destroy', $ticket->number) }}" onsubmit="return confirm(@js(__('Delete this? You will not see it any more.')))">
                                @csrf @method('DELETE')
                                <button type="submit" class="inline-flex min-h-11 items-center text-gray-600 underline hover:text-red-700">{{ __('Delete') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        </x-foundation::card>

        {{-- The conversation. --}}
        @if ($ticket->thread->isNotEmpty())
            @include('foundation::feedback.partials.thread', ['ticket' => $ticket, 'messages' => $ticket->thread, 'viewer' => auth()->user(), 'staff' => false])
        @endif

        {{-- Done: how did we do? --}}
        @if ($isAuthor && $ticket->isClosedState() && ! $ticket->trashed())
            <x-foundation::card class="p-4 sm:p-6">
                @if ($ticket->rating)
                    <p class="text-sm text-gray-700">{{ __('You rated this :n out of 5. Thank you.', ['n' => $ticket->rating]) }}</p>
                @else
                    <form x-data x-unsaved method="POST" action="{{ route('foundation.feedback.rate', $ticket->number) }}" class="space-y-3">
                        @csrf
                        <fieldset>
                            <legend class="text-sm font-medium text-gray-900">{{ __('How did we do?') }}</legend>
                            <div class="mt-1 flex gap-1">
                                @foreach ([1, 2, 3, 4, 5] as $n)
                                    <label class="relative">
                                        <input type="radio" name="rating" value="{{ $n }}" required class="peer sr-only">
                                        <span class="grid h-11 w-11 cursor-pointer place-items-center rounded-lg border border-gray-300 text-sm font-semibold text-gray-700 peer-checked:border-gray-900 peer-checked:bg-gray-900 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500">{{ $n }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <p class="mt-1 text-xs text-gray-500">{{ __('1 is poor, 5 is great.') }}</p>
                        </fieldset>
                        <x-foundation::input name="comment" maxlength="1000" :placeholder="__('Anything to add? (optional)')" class="block w-full" />
                        <x-foundation::button variant="secondary">{{ __('Send') }}</x-foundation::button>
                    </form>
                @endif
            </x-foundation::card>
        @endif

        {{-- Reply, close, reopen. --}}
        @if ($canReply)
            <x-foundation::card class="p-4 sm:p-6">
                <form x-data x-unsaved method="POST" action="{{ route('foundation.feedback.reply', $ticket->number) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <label for="reply-body" class="block text-sm font-medium text-gray-800">{{ $isAuthor ? __('Reply') : __('Add a comment') }}</label>
                    <textarea id="reply-body" name="body" rows="4" maxlength="10000" class="block w-full rounded-md border-gray-300 shadow-sm"></textarea>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-foundation::button>{{ __('Send') }}</x-foundation::button>
                        @if ($isAuthor)
                            <input type="file" name="files[]" multiple accept="image/*,.pdf,.txt,.log,.csv,.json" class="max-w-full text-sm text-gray-600 file:mr-3 file:min-h-11 file:rounded-md file:border-0 file:bg-gray-100 file:px-4 file:text-sm file:font-medium" aria-label="{{ __('Attach a file') }}">
                        @endif
                    </div>
                </form>
            </x-foundation::card>
        @endif

        @if ($isAuthor && ! $ticket->trashed())
            <div class="flex flex-wrap gap-3">
                @if ($ticket->state() === 'closed' || $ticket->state() === 'resolved')
                    <form method="POST" action="{{ route('foundation.feedback.reopen', $ticket->number) }}">
                        @csrf
                        <x-foundation::button variant="secondary">{{ __('Reopen') }}</x-foundation::button>
                    </form>
                @else
                    <form method="POST" action="{{ route('foundation.feedback.close', $ticket->number) }}">
                        @csrf
                        <x-foundation::button variant="secondary">{{ __('Close this') }}</x-foundation::button>
                    </form>
                @endif
            </div>
        @endif
    </x-foundation::page>
</x-dynamic-component>
