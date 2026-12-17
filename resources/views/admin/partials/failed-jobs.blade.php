{{-- Failed queue jobs: when, where, which class and the first line of the error. Never the payload. --}}
<section id="failed-jobs" aria-labelledby="foundation-failed-jobs" class="space-y-2">
    <h2 id="foundation-failed-jobs" class="px-1 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Failed jobs') }}</h2>
    <x-foundation::flash bag="queue" />
    <x-foundation::card class="overflow-hidden">
        @if ($failedTotal === 0)
            <p class="px-5 py-4 text-sm text-gray-500 sm:px-6">{{ __('No failed jobs.') }}</p>
        @else
            <div class="flex flex-wrap items-center gap-3 border-b border-gray-100 px-5 py-3 sm:px-6">
                <p class="min-w-0 flex-1 text-sm text-gray-600">
                    {{ trans_choice(':count failed job|:count failed jobs', $failedTotal) }}@if ($failedTotal > count($failedJobs)). {{ __('Showing the newest :count.', ['count' => count($failedJobs)]) }}@endif
                </p>
                <form method="POST" action="{{ route('foundation.admin.failed-jobs.retry-all') }}">
                    @csrf
                    <x-foundation::button type="submit">{{ __('Retry all') }}</x-foundation::button>
                </form>
                <form method="POST" action="{{ route('foundation.admin.failed-jobs.clear') }}" onsubmit="return confirm(@js(__('Delete all failed jobs? They cannot be retried afterwards.')))">
                    @csrf
                    @method('DELETE')
                    <x-foundation::button variant="secondary" type="submit">{{ __('Clear all') }}</x-foundation::button>
                </form>
            </div>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($failedJobs as $job)
                    <li class="flex flex-col gap-2 px-5 py-3 sm:flex-row sm:items-start sm:gap-4 sm:px-6">
                        <div class="min-w-0 flex-1">
                            <p class="break-all font-medium text-gray-900">{{ $job['job'] }}</p>
                            <p class="text-xs text-gray-500">
                                @if ($job['failed_at'])
                                    <time datetime="{{ $job['failed_at']->toIso8601String() }}">{{ $job['failed_at']->format('Y-m-d H:i:s T') }}</time>
                                    <span aria-hidden="true">·</span>
                                @endif
                                {{ __('queue :queue', ['queue' => $job['queue']]) }}
                            </p>
                            <p class="mt-1 break-words text-gray-600">{{ $job['error'] }}</p>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <form method="POST" action="{{ route('foundation.admin.failed-jobs.retry', $job['id']) }}">
                                @csrf
                                <x-foundation::button variant="secondary" type="submit">{{ __('Retry') }}</x-foundation::button>
                            </form>
                            <form method="POST" action="{{ route('foundation.admin.failed-jobs.destroy', $job['id']) }}" onsubmit="return confirm(@js(__('Delete this failed job? It cannot be retried afterwards.')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="inline-flex min-h-11 items-center px-2 text-sm font-medium text-red-600 hover:text-red-800">{{ __('Delete') }}</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-foundation::card>
</section>
