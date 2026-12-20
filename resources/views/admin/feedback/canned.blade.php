<x-dynamic-component :component="$layout" :title="__('Saved replies')">
    <x-foundation::unsaved-changes />
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin.feedback') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('Feedback') }}
            </a>
            <x-foundation::page-header :title="__('Saved replies')" :subtitle="__('Answers you use often. {name} becomes the person\'s name and {number} the ticket number.')" class="!mb-0" />
        </div>
        <x-foundation::flash />

        <x-foundation::card class="divide-y divide-gray-100">
            @forelse ($replies as $reply)
                <details class="px-4 py-3 sm:px-6">
                    <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 font-medium text-gray-900">{{ $reply->title }} @if ($reply->type) <span class="text-xs font-normal text-gray-500">{{ $feedback->typePlural($reply->type) }}</span> @endif</summary>
                    <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.feedback.canned.update', $reply) }}" class="mt-2 space-y-3">
                        @csrf @method('PUT')
                        @include('foundation::admin.feedback.partials.canned-fields', ['reply' => $reply])
                        <x-foundation::button>{{ __('Save') }}</x-foundation::button>
                    </form>
                    <form method="POST" action="{{ route('foundation.admin.feedback.canned.destroy', $reply) }}" class="mt-2" data-foundation-confirm="{{ __('Delete this saved reply?') }}">@csrf @method('DELETE')<button type="submit" class="min-h-11 text-sm text-red-700 underline">{{ __('Delete') }}</button></form>
                </details>
            @empty
                <p class="px-4 py-6 text-center text-sm text-gray-500 sm:px-6">{{ __('No saved replies yet.') }}</p>
            @endforelse
        </x-foundation::card>

        <x-foundation::card class="p-4 sm:p-6">
            <h2 class="font-semibold text-gray-900">{{ __('Add a saved reply') }}</h2>
            <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.feedback.canned.store') }}" class="mt-3 space-y-3">
                @csrf
                @include('foundation::admin.feedback.partials.canned-fields', ['reply' => null])
                <x-foundation::button>{{ __('Add') }}</x-foundation::button>
            </form>
        </x-foundation::card>
    </x-foundation::page>
</x-dynamic-component>
