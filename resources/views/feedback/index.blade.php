<x-dynamic-component :component="$layout" :title="__('Help and feedback')">
    <x-foundation::page class="space-y-5">
        <x-foundation::page-header :title="__('Help and feedback')" :subtitle="__('What you have told us, and what we said back.')" />

        <x-foundation::flash />

        <div class="grid gap-3 sm:grid-cols-3">
            @foreach ($feedback->types() as $key => $type)
                <a href="{{ route('foundation.feedback.create', ['type' => $key]) }}" class="group rounded-xl border border-gray-200 bg-white p-4 hover:border-gray-400 focus:border-gray-400 focus:outline-none">
                    <span class="block font-semibold text-gray-900">{{ match ($key) { 'bug' => __('Report a problem'), 'feature' => __('Suggest an idea'), 'support' => __('Ask a question'), default => __('Send :type', ['type' => strtolower($feedback->typeLabel($key))]) } }}</span>
                    <span class="mt-0.5 block text-sm text-gray-600">{{ __($type['help'] ?? '') }}</span>
                </a>
            @endforeach
        </div>

        @if (config('foundation.feedback.ideas.enabled', true) && \Illuminate\Support\Facades\Route::has('foundation.feedback.ideas'))
            <p class="text-sm text-gray-600">
                {{ __('Want to see what others have asked for?') }}
                <a href="{{ route('foundation.feedback.ideas') }}" class="font-medium text-gray-900 underline">{{ __('Browse and vote on ideas') }}</a>
            </p>
        @endif

        <div class="flex gap-2 border-b border-gray-200 text-sm" role="tablist">
            <a href="{{ route('foundation.feedback.index') }}" role="tab" aria-selected="{{ $tab === 'open' ? 'true' : 'false' }}" @class(['-mb-px inline-flex min-h-11 items-center border-b-2 px-3 font-medium', 'border-gray-900 text-gray-900' => $tab === 'open', 'border-transparent text-gray-500 hover:text-gray-800' => $tab !== 'open'])>{{ __('Open') }} <span class="ml-1.5 text-gray-400">{{ $openCount }}</span></a>
            <a href="{{ route('foundation.feedback.index', ['tab' => 'done']) }}" role="tab" aria-selected="{{ $tab === 'done' ? 'true' : 'false' }}" @class(['-mb-px inline-flex min-h-11 items-center border-b-2 px-3 font-medium', 'border-gray-900 text-gray-900' => $tab === 'done', 'border-transparent text-gray-500 hover:text-gray-800' => $tab !== 'done'])>{{ __('Done') }} <span class="ml-1.5 text-gray-400">{{ $doneCount }}</span></a>
        </div>

        <x-foundation::card class="overflow-hidden">
            <ul class="divide-y divide-gray-100">
                @forelse ($tickets as $ticket)
                    @php($answered = $ticket->last_staff_activity_at && (! $ticket->last_user_activity_at || $ticket->last_staff_activity_at->gt($ticket->last_user_activity_at)))
                    <li>
                        <a href="{{ route('foundation.feedback.show', $ticket->number) }}" class="flex min-h-14 items-center gap-3 px-4 py-3 hover:bg-gray-50 focus:bg-gray-50 focus:outline-none sm:px-6">
                            <span class="min-w-0 flex-1">
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="truncate font-medium text-gray-900">{{ $ticket->subject }}</span>
                                    @if ($answered && $ticket->state() !== 'closed')
                                        <span class="inline-flex items-center gap-1 rounded-full bg-indigo-600 px-2 py-0.5 text-xs font-medium text-white">{{ __('New reply') }}</span>
                                    @endif
                                </span>
                                <span class="block text-xs text-gray-500">#{{ $ticket->number }} · {{ $ticket->typeLabel() }} · <x-foundation::time :value="$ticket->last_activity_at ?? $ticket->created_at" format="relative" /></span>
                            </span>
                            <x-foundation::ticket-status :ticket="$ticket" />
                        </a>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-gray-500">
                        {{ $tab === 'done' ? __('Nothing finished yet.') : __('Nothing open. If something is wrong or missing, tell us above.') }}
                    </li>
                @endforelse
            </ul>
        </x-foundation::card>

        {{ $tickets->links() }}
    </x-foundation::page>
</x-dynamic-component>
