@props(['label' => null])

{{--
    A bell that links to the notification page, with the unread count. Put it in the app's header.
    Shows nothing for guests or when foundation.notifications.routes is off.
--}}
@auth
    @if (\Illuminate\Support\Facades\Route::has('foundation.notifications'))
        @php($count = (int) rescue(fn () => auth()->user()->unreadNotifications()->count(), 0, false))
        @php($label ??= $count > 0 ? trans_choice('Notifications, :count unread|Notifications, :count unread', $count, ['count' => $count]) : __('Notifications'))
        <a href="{{ route('foundation.notifications') }}" aria-label="{{ $label }}" {{ $attributes->merge(['class' => 'relative inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-gray-500 hover:text-gray-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500']) }}>
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
            @if ($count > 0)
                <span class="absolute right-1 top-1 min-w-[1.125rem] rounded-full bg-red-600 px-1 text-center text-[10px] font-semibold leading-[1.125rem] text-white" aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</span>
            @endif
        </a>
    @endif
@endauth
