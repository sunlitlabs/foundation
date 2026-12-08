{{-- Files on a ticket or a reply: pictures as thumbnails, anything else as a link. --}}
@if ($attachments->isNotEmpty())
    <ul class="mt-2 flex flex-wrap gap-2">
        @foreach ($attachments as $attachment)
            <li>
                @if ($attachment->isImage())
                    <a href="{{ route('foundation.feedback.attachment', $attachment) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg border border-gray-200 hover:border-gray-400">
                        <img src="{{ route('foundation.feedback.attachment', $attachment) }}" alt="{{ $attachment->kind === 'screenshot' ? __('Screenshot') : $attachment->name }}" loading="lazy" class="max-h-40 max-w-[16rem] object-cover">
                    </a>
                @else
                    <a href="{{ route('foundation.feedback.attachment', $attachment) }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">
                        <svg class="h-4 w-4 text-gray-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8 4a3 3 0 0 0-3 3v4a5 5 0 0 0 10 0V7a1 1 0 1 1 2 0v4a7 7 0 1 1-14 0V7a5 5 0 0 1 10 0v4a3 3 0 1 1-6 0V7a1 1 0 0 1 2 0v4a1 1 0 1 0 2 0V7a3 3 0 0 0-3-3Z" clip-rule="evenodd"/></svg>
                        {{ $attachment->name }} <span class="text-gray-400">{{ \Illuminate\Support\Number::fileSize($attachment->size) }}</span>
                    </a>
                @endif
            </li>
        @endforeach
    </ul>
@endif
