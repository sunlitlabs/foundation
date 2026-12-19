<x-dynamic-component :component="$layout" :title="'#'.$ticket->number.' '.$ticket->subject">
    <x-foundation::unsaved-changes />
    @php($ctx = $ticket->context ?? [])
    @php($statuses = $feedback->statusesFor($ticket->type))
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin.feedback') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('Feedback') }}
            </a>
            <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-500">
                <span>#{{ $ticket->number }} · {{ $ticket->typeLabel() }}</span>
                <x-foundation::ticket-status :ticket="$ticket" />
                @if ($ticket->trashed()) <span class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-800">{{ __('Deleted') }}@if ($ticket->deleted_by && (string) $ticket->deleted_by === (string) $ticket->user_id) {{ __('by the person') }}@endif</span> @endif
                @if ($ticket->mergedInto) <a href="{{ route('foundation.admin.feedback.show', $ticket->mergedInto->number) }}" class="underline">{{ __('Folded into #:n', ['n' => $ticket->mergedInto->number]) }}</a> @endif
            </div>
            <h1 class="mt-1 text-xl font-semibold text-gray-900 sm:text-2xl">{{ $ticket->subject }}</h1>
        </div>

        <x-foundation::flash />
        @error('feedback') <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ $message }}</div> @enderror

        @if ($ticket->trashed() && $canManage)
            <form method="POST" action="{{ route('foundation.admin.feedback.restore', $ticket->number) }}" class="flex items-center gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                @csrf <span>{{ __('This is deleted. The person cannot see it.') }}</span>
                <x-foundation::button variant="secondary">{{ __('Restore') }}</x-foundation::button>
            </form>
        @endif

        <div class="grid gap-5 lg:grid-cols-3 lg:items-start">
            <div class="space-y-5 lg:col-span-2">
                <x-foundation::card class="p-4 sm:p-6">
                    <p class="text-xs text-gray-500">{{ $ticket->submitter?->name ?? __('Someone') }} · <x-foundation::time :value="$ticket->created_at" />@if ($ticket->edited_at) · {{ \Sunlit\Foundation\Support\Time::sentence(__('edited :when'), $ticket->edited_at, 'relative') }}@endif</p>
                    <x-foundation::ticket-text :text="$ticket->body" class="mt-2 text-gray-800" />
                    @if ($ticket->expected)
                        <p class="mt-3 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Expected') }}</p>
                        <x-foundation::ticket-text :text="$ticket->expected" class="text-gray-800" />
                    @endif
                    @include('foundation::feedback.partials.attachments', ['attachments' => $ticket->attachments])
                    @if ($ticket->revisions->isNotEmpty())
                        <details class="mt-3 text-xs text-gray-500">
                            <summary class="cursor-pointer">{{ __('What it said before it was edited') }}</summary>
                            @foreach ($ticket->revisions as $revision)
                                <div class="mt-2 rounded bg-gray-50 p-2"><span class="font-medium">{{ $revision->editor?->name }} · <x-foundation::time :value="$revision->created_at" format="relative" /></span>
                                    @foreach ($revision->before as $field => $was) <x-foundation::ticket-text :text="$field.': '.$was" /> @endforeach
                                </div>
                            @endforeach
                        </details>
                    @endif
                </x-foundation::card>

                @include('foundation::feedback.partials.thread', ['ticket' => $ticket, 'messages' => $ticket->messages, 'viewer' => $viewer, 'staff' => true])

                @if ($canReply && ! $ticket->trashed())
                    <x-foundation::card class="p-4 sm:p-6">
                        <form x-unsaved method="POST" action="{{ route('foundation.admin.feedback.reply', $ticket->number) }}" enctype="multipart/form-data" class="space-y-3"
                              x-data="{ kind: 'reply', body: @js(old('body', '')), canned: @js($canned->map(fn ($c) => ['title' => $c->title, 'body' => $c->body])->values()),
                                        insert(i) { if (i === '') return; const t = this.canned[i].body.replaceAll('{name}', @js($ticket->submitter?->name ?? '')).replaceAll('{number}', @js((string) $ticket->number)); this.body = this.body ? this.body + '\n\n' + t : t; } }">
                            @csrf
                            <div class="flex gap-2" role="tablist">
                                <label class="cursor-pointer"><input type="radio" name="kind" value="reply" x-model="kind" class="peer sr-only"><span class="inline-flex min-h-11 items-center rounded-full border border-gray-300 px-4 text-sm font-medium peer-checked:border-gray-900 peer-checked:bg-gray-900 peer-checked:text-white">{{ __('Reply to :name', ['name' => $ticket->submitter?->name ?? __('them')]) }}</span></label>
                                <label class="cursor-pointer"><input type="radio" name="kind" value="note" x-model="kind" class="peer sr-only"><span class="inline-flex min-h-11 items-center rounded-full border border-gray-300 px-4 text-sm font-medium peer-checked:border-amber-600 peer-checked:bg-amber-500 peer-checked:text-white">{{ __('Note for the team') }}</span></label>
                            </div>
                            <textarea name="body" rows="5" x-model="body" maxlength="10000" aria-label="{{ __('Message') }}" :class="kind === 'note' ? 'bg-amber-50 border-amber-300' : ''" class="block w-full rounded-md border-gray-300 shadow-sm"></textarea>
                            <p x-show="kind === 'note'" x-cloak class="text-xs text-amber-800">{{ __('Only the team sees notes. Type @ and a teammate\'s name to tell them.') }}</p>
                            <div class="flex flex-wrap items-center gap-3">
                                <x-foundation::button>{{ __('Send') }}</x-foundation::button>
                                <template x-if="kind === 'reply'">
                                    <span class="flex flex-wrap items-center gap-3">
                                        <label class="text-sm text-gray-600">{{ __('Then') }}
                                            <select name="status" class="ml-1 min-h-11 rounded-md border-gray-300 text-sm shadow-sm">
                                                <option value="">{{ __('keep it :s', ['s' => strtolower($ticket->statusLabel())]) }}</option>
                                                @foreach ($statuses as $status) @continue($status === $ticket->status)
                                                    <option value="{{ $status }}" @selected($status === $feedback->statusFor($ticket->type, 'waiting') && $ticket->state() === 'open')>{{ __('set to :s', ['s' => strtolower($feedback->statusLabel($status))]) }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        @if ($canned->isNotEmpty())
                                            <select x-on:change="insert($event.target.value); $event.target.value = ''" aria-label="{{ __('Insert a saved reply') }}" class="min-h-11 rounded-md border-gray-300 text-sm shadow-sm">
                                                <option value="">{{ __('Saved reply…') }}</option>
                                                <template x-for="(c, i) in canned" :key="i"><option :value="i" x-text="c.title"></option></template>
                                            </select>
                                        @endif
                                        <input type="file" name="files[]" multiple aria-label="{{ __('Attach a file') }}" class="max-w-full text-sm text-gray-600 file:mr-3 file:min-h-11 file:rounded-md file:border-0 file:bg-gray-100 file:px-4 file:text-sm file:font-medium">
                                    </span>
                                </template>
                            </div>
                        </form>
                    </x-foundation::card>
                @endif

                @if ($ctx !== [] || $ticket->page_url)
                    <x-foundation::card class="p-4 text-sm sm:p-6">
                        <h2 class="font-semibold text-gray-900">{{ __('Technical details') }}</h2>
                        <dl class="mt-2 grid gap-x-6 gap-y-2 sm:grid-cols-2">
                            @if ($ticket->page_url) <div class="sm:col-span-2"><dt class="text-xs text-gray-500">{{ __('Page') }}</dt><dd class="break-all">{{ $ticket->page_url }}</dd></div> @endif
                            @if ($ticket->app_version) <div><dt class="text-xs text-gray-500">{{ __('App version') }}</dt><dd>{{ $ticket->app_version }}</dd></div> @endif
                            @if ($ctx['app']['route'] ?? null) <div><dt class="text-xs text-gray-500">{{ __('Route') }}</dt><dd>{{ $ctx['app']['route'] }}</dd></div> @endif
                            @foreach ($ctx['env'] ?? [] as $key => $value)
                                <div><dt class="text-xs text-gray-500">{{ \Illuminate\Support\Str::headline($key) }}</dt><dd class="break-words">{{ is_bool($value) ? ($value ? __('yes') : __('no')) : $value }}</dd></div>
                            @endforeach
                        </dl>
                        @foreach (['server_errors' => __('Server errors for this session'), 'errors' => __('Errors in the browser'), 'requests' => __('Failed requests'), 'steps' => __('What they did before')] as $key => $heading)
                            @if (! empty($ctx[$key]))
                                <h3 class="mt-4 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $heading }}</h3>
                                <ul class="mt-1 space-y-1 font-mono text-xs text-gray-700">
                                    @foreach ($ctx[$key] as $row)
                                        <li class="break-words">{{ collect($row)->except(['id'])->map(fn ($v, $k) => $k === 'seconds_ago' ? $v.'s ago' : (is_array($v) ? json_encode($v) : $v))->filter()->implode(' · ') }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        @endforeach
                    </x-foundation::card>
                @endif
            </div>

            <aside class="space-y-5 text-sm">
                <x-foundation::card class="space-y-3 p-4">
                    <div>
                        <p class="text-xs text-gray-500">{{ __('From') }}</p>
                        @if ($ticket->submitter)
                            <p class="font-medium text-gray-900">@if ($canAccounts)<a href="{{ route('foundation.admin.feedback.people', $ticket->submitter->getKey()) }}" class="underline">{{ $ticket->submitter->name }}</a>@else {{ $ticket->submitter->name }} @endif</p>
                            <p class="text-gray-500">{{ $ticket->submitter->email }}</p>
                        @else <p>{{ __('Unknown') }}</p> @endif
                        @if ($account && $accountKey && $canAccounts)
                            <p class="mt-1"><a href="{{ route('foundation.admin.feedback.accounts', [$accountKey, $account->getKey()]) }}" class="underline">{{ $feedback->accountModels()[$accountKey]['label'] }}: {{ $account->{$feedback->accountModels()[$accountKey]['name']} }}</a></p>
                        @endif
                    </div>
                    @if ($canReply && ! $ticket->trashed())
                        <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.feedback.status', $ticket->number) }}" class="flex gap-2">
                            @csrf
                            <select name="status" aria-label="{{ __('Status') }}" class="min-h-11 min-w-0 flex-1 rounded-md border-gray-300 text-sm shadow-sm">
                                @foreach ($statuses as $status) <option value="{{ $status }}" @selected($status === $ticket->status)>{{ $feedback->statusLabel($status) }}</option> @endforeach
                            </select>
                            <x-foundation::button variant="secondary">{{ __('Set') }}</x-foundation::button>
                        </form>
                        <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.feedback.assign', $ticket->number) }}" class="flex gap-2">
                            @csrf
                            <select name="assignee" aria-label="{{ __('Assigned to') }}" class="min-h-11 min-w-0 flex-1 rounded-md border-gray-300 text-sm shadow-sm">
                                <option value="">{{ __('Nobody') }}</option>
                                @foreach ($staff as $member) <option value="{{ $member->getKey() }}" @selected((string) $member->getKey() === (string) $ticket->assigned_to)>{{ $member->name }}@if ($member->is($viewer)) ({{ __('you') }})@endif</option> @endforeach
                            </select>
                            <x-foundation::button variant="secondary">{{ __('Assign') }}</x-foundation::button>
                        </form>
                    @else
                        <p>{{ __('Assigned to') }}: {{ $ticket->assignee?->name ?? __('nobody') }}</p>
                    @endif
                    <p class="text-gray-600">{{ __('Priority') }}: {{ $feedback->priorityLabel($ticket->priority) }}@if ($ticket->category) · {{ $ticket->category }}@endif</p>
                    @if ($ticket->tags) <p class="flex flex-wrap gap-1">@foreach ($ticket->tags as $tag) <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs">{{ $tag }}</span> @endforeach</p> @endif
                    @if ($ticket->type === 'feature') <p class="text-gray-600">{{ trans_choice(':count vote|:count votes', $ticket->votes_count) }} · {{ $ticket->is_public ? __('on the ideas board') : __('private') }}</p> @endif
                    @if ($ticket->rating) <p class="text-gray-600">{{ __('Rated :n/5', ['n' => $ticket->rating]) }}@if ($ticket->rating_comment): “{{ $ticket->rating_comment }}”@endif</p> @endif
                    <p class="text-xs text-gray-500">@if ($ticket->first_response_at) {{ __('First answer after :t.', ['t' => $ticket->created_at->diffForHumans($ticket->first_response_at, true)]) }} @else {{ __('Not answered yet.') }} @endif</p>
                </x-foundation::card>

                @if ($canManage && ! $ticket->trashed())
                    <x-foundation::card class="p-4">
                        <details>
                            <summary class="flex min-h-11 cursor-pointer items-center font-medium text-gray-800">{{ __('Priority, tags and more') }}</summary>
                            <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.feedback.update', $ticket->number) }}" class="mt-2 space-y-3">
                                @csrf @method('PATCH')
                                <label class="block text-gray-700">{{ __('Priority') }}
                                    <select name="priority" class="mt-1 block min-h-11 w-full rounded-md border-gray-300 text-sm shadow-sm">@foreach ($feedback->priorities() as $key => $label) <option value="{{ $key }}" @selected($key === $ticket->priority)>{{ __($label) }}</option> @endforeach</select></label>
                                <label class="block text-gray-700">{{ __('Kind') }}
                                    <select name="type" class="mt-1 block min-h-11 w-full rounded-md border-gray-300 text-sm shadow-sm">@foreach ($feedback->types() as $key => $t) <option value="{{ $key }}" @selected($key === $ticket->type)>{{ $feedback->typeLabel($key) }}</option> @endforeach</select></label>
                                <label class="block text-gray-700">{{ __('Tags (comma separated)') }}
                                    <x-foundation::input name="tags" :value="implode(', ', $ticket->tags ?? [])" class="mt-1 block w-full" /></label>
                                @if ($feedback->categoriesFor($ticket->type) !== [])
                                    <label class="block text-gray-700">{{ __('Topic') }}
                                        <select name="category" class="mt-1 block min-h-11 w-full rounded-md border-gray-300 text-sm shadow-sm"><option value="">{{ __('None') }}</option>@foreach ($feedback->categoriesFor($ticket->type) as $c) <option value="{{ $c }}" @selected($c === $ticket->category)>{{ $c }}</option> @endforeach</select></label>
                                @endif
                                @if ($ticket->type === 'feature')
                                    <input type="hidden" name="is_public" value="0">
                                    <label class="flex min-h-11 items-center gap-2"><input type="checkbox" name="is_public" value="1" class="rounded border-gray-300" @checked($ticket->is_public)> {{ __('Show on the ideas board') }}</label>
                                @endif
                                <x-foundation::button>{{ __('Save') }}</x-foundation::button>
                            </form>
                            <form method="POST" action="{{ route('foundation.admin.feedback.merge', $ticket->number) }}" class="mt-4 flex gap-2">
                                @csrf
                                <x-foundation::input type="number" name="into" min="1" :placeholder="__('Fold into #')" aria-label="{{ __('Fold into ticket number') }}" class="block min-w-0 flex-1" />
                                <x-foundation::button variant="secondary">{{ __('Fold') }}</x-foundation::button>
                            </form>
                            <form method="POST" action="{{ route('foundation.admin.feedback.destroy', $ticket->number) }}" class="mt-3" onsubmit="return confirm(@js(__('Delete this ticket? It goes in the bin.')))">
                                @csrf @method('DELETE')
                                <button type="submit" class="min-h-11 text-red-700 underline">{{ __('Delete ticket') }}</button>
                            </form>
                        </details>
                    </x-foundation::card>
                @endif

                @if ($ticket->submitter && $canAccounts)
                    <x-foundation::card class="space-y-2 p-4">
                        <h2 class="font-medium text-gray-900">{{ __('Notes about :name', ['name' => $ticket->submitter->name]) }}</h2>
                        @forelse ($submitterNotes as $note)
                            <p class="rounded bg-amber-50 p-2 text-gray-800">@if ($note->pinned) 📌 @endif{{ \Illuminate\Support\Str::limit($note->body, 160) }} <span class="block text-xs text-gray-500">{{ $note->author?->name }} · <x-foundation::time :value="$note->created_at" format="relative" /></span></p>
                        @empty <p class="text-gray-500">{{ __('No notes yet.') }}</p> @endforelse
                        @if ($canNotes)
                            <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.feedback.people.notes', $ticket->submitter->getKey()) }}" class="space-y-2">
                                @csrf
                                <textarea name="body" rows="2" required maxlength="5000" aria-label="{{ __('Add a note') }}" class="block w-full rounded-md border-gray-300 text-sm shadow-sm"></textarea>
                                <x-foundation::button variant="secondary">{{ __('Add note') }}</x-foundation::button>
                            </form>
                        @endif
                        <a href="{{ route('foundation.admin.feedback.people', $ticket->submitter->getKey()) }}" class="inline-block underline">{{ __('All tickets and notes') }}</a>
                        @if ($others->isNotEmpty())
                            <ul class="border-t border-gray-100 pt-2">@foreach ($others as $other) <li><a href="{{ route('foundation.admin.feedback.show', $other->number) }}" class="underline">#{{ $other->number }} {{ \Illuminate\Support\Str::limit($other->subject, 36) }}</a> <x-foundation::ticket-status :ticket="$other" /></li> @endforeach</ul>
                        @endif
                    </x-foundation::card>
                @endif
            </aside>
        </div>
    </x-foundation::page>
</x-dynamic-component>
