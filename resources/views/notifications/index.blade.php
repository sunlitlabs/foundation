<x-dynamic-component :component="$layout" :title="__('Notifications')">
    <x-foundation::unsaved-changes />
    <x-foundation::page class="space-y-5">
        <x-foundation::page-header :title="__('Notifications')" :subtitle="$unread > 0 ? trans_choice(':count unread|:count unread', $unread, ['count' => $unread]) : __('You are all caught up.')" class="!mb-0">
            @if ($unread > 0)
                <x-slot:actions>
                    <form method="POST" action="{{ route('foundation.notifications.read-all') }}">
                        @csrf
                        <x-foundation::button type="submit" variant="secondary">{{ __('Mark all read') }}</x-foundation::button>
                    </form>
                </x-slot:actions>
            @endif
        </x-foundation::page-header>

        <x-foundation::flash />

        <x-foundation::card class="overflow-hidden">
            <ul class="divide-y divide-gray-100">
                @forelse ($notifications as $notification)
                    @php($data = $notification->data)
                    @php($isUnread = $notification->read_at === null)
                    <li class="flex items-start gap-3 px-4 py-4 sm:px-6">
                        <span class="mt-2 h-2 w-2 shrink-0 rounded-full {{ $isUnread ? 'bg-[color:var(--foundation-accent,#2563eb)]' : 'bg-transparent' }}" @if ($isUnread) title="{{ __('Unread') }}" @endif aria-hidden="true"></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm {{ $isUnread ? 'font-semibold text-gray-900' : 'font-medium text-gray-700' }}">{{ $data['title'] ?? __('Notification') }}</p>
                            @if (! empty($data['body']))
                                <p class="mt-0.5 text-sm text-gray-600">{{ $data['body'] }}</p>
                            @endif
                            <p class="mt-1 text-xs text-gray-500"><time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->diffForHumans() }}</time></p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            @if (! empty($data['url']))
                                <form method="POST" action="{{ route('foundation.notifications.read', $notification->id) }}">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-11 items-center rounded-md px-2 text-sm font-medium text-[color:var(--foundation-accent,#2563eb)] hover:underline">{{ __('Open') }}</button>
                                </form>
                            @elseif ($isUnread)
                                <form method="POST" action="{{ route('foundation.notifications.read', $notification->id) }}">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-11 items-center rounded-md px-2 text-sm text-gray-600 hover:text-gray-900">{{ __('Mark read') }}</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('foundation.notifications.destroy', $notification->id) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-gray-400 hover:text-gray-700" aria-label="{{ __('Delete') }}">
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M5.3 5.3a1 1 0 0 1 1.4 0L10 8.6l3.3-3.3a1 1 0 1 1 1.4 1.4L11.4 10l3.3 3.3a1 1 0 0 1-1.4 1.4L10 11.4l-3.3 3.3a1 1 0 0 1-1.4-1.4L8.6 10 5.3 6.7a1 1 0 0 1 0-1.4Z"/></svg>
                                </button>
                            </form>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-gray-500 sm:px-6">{{ __('Nothing here yet. Notifications about your groups and activity show up in this list.') }}</li>
                @endforelse
            </ul>
        </x-foundation::card>

        {{ $notifications->links() }}

        <x-foundation::card class="p-4 sm:p-6">
            <h2 class="text-base font-semibold text-gray-900">{{ __('How you get notified') }}</h2>

            @if (count($kinds) > 0)
                <form x-data x-unsaved method="POST" action="{{ route('foundation.notifications.preferences') }}" class="mt-4 space-y-3">
                    @csrf
                    @method('PATCH')
                    @foreach ($kinds as $kind)
                        <label class="flex min-h-11 items-center gap-3 text-sm text-gray-800">
                            <input type="checkbox" name="kinds[{{ $kind }}]" value="1" @checked($user->wantsNotification($kind)) class="h-5 w-5 rounded border-gray-300">
                            <span>{{ method_exists($user, 'notificationKindLabel') ? $user->notificationKindLabel($kind) : \Illuminate\Support\Str::headline($kind) }}</span>
                        </label>
                    @endforeach
                    <x-foundation::button type="submit">{{ __('Save') }}</x-foundation::button>
                </form>
            @endif

            @if ($canTest)
                <x-foundation::push-device class="mt-6 border-t border-gray-100 pt-5" />
            @endif
        </x-foundation::card>
    </x-foundation::page>
</x-dynamic-component>
