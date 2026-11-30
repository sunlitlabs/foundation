<x-dynamic-component :component="$layout" :title="__('Users')">
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('System') }}
            </a>
            <x-foundation::page-header :title="__('Users and system admins')" :subtitle="__('System admins can manage the whole install, across every group in it.')" class="!mb-0" />
        </div>

        <form method="GET" action="{{ route('foundation.admin.users') }}" role="search" class="relative">
            <label for="foundation-user-search" class="sr-only">{{ __('Search name or email') }}</label>
            <x-foundation::input id="foundation-user-search" type="search" name="q" :value="$search" :placeholder="__('Search name or email')" class="block w-full" />
        </form>

        <x-foundation::flash bag="users" />

        @unless ($canToggle)
            <p class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">{{ __('This app decides who is a system admin with its own rule, so it is managed elsewhere.') }}</p>
        @endunless

        <x-foundation::card class="overflow-hidden">
            <ul class="divide-y divide-gray-100">
                @forelse ($users as $user)
                    @php($isAdmin = $admins->check($user))
                    @php($waiting = $approval && $user->approved_at === null && ! $isAdmin)
                    @php($isYou = $user->is(auth()->user()))
                    <li class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:px-6">
                        <div class="flex min-w-0 items-center gap-3 sm:flex-1">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-gray-100 text-sm font-semibold text-gray-700" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $user->name, 0, 1)) }}</span>
                            <div class="min-w-0">
                                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 font-medium text-gray-900">
                                    <span class="truncate">{{ $user->name }}</span>
                                    @if ($isYou)
                                        <span class="text-xs font-normal text-gray-500">{{ __('(you)') }}</span>
                                    @endif
                                    @if ($isAdmin)
                                        <x-foundation::badge>{{ __('System admin') }}</x-foundation::badge>
                                    @endif
                                    @if ($waiting)
                                        <x-foundation::badge tone="warning">{{ __('Waiting') }}</x-foundation::badge>
                                    @endif
                                </p>
                                <p class="truncate text-sm text-gray-500">{{ $user->email }}</p>
                            </div>
                        </div>
                        @if ($waiting || ($canToggle && ! ($isAdmin && $isYou)))
                            <div class="flex shrink-0 flex-wrap gap-2 sm:justify-end">
                                @if ($waiting)
                                    <form method="POST" action="{{ route('foundation.admin.users.approve', $user->getKey()) }}">
                                        @csrf
                                        <x-foundation::button>{{ __('Approve') }}</x-foundation::button>
                                    </form>
                                @endif
                                @if ($canToggle && ! ($isAdmin && $isYou))
                                    <form method="POST" action="{{ route('foundation.admin.users.admin', $user->getKey()) }}">
                                        @csrf
                                        <x-foundation::button variant="secondary" type="submit">{{ $isAdmin ? __('Remove system admin') : __('Make system admin') }}</x-foundation::button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-gray-500">{{ $search !== '' ? __('No users match that search.') : __('No users yet.') }}</li>
                @endforelse
            </ul>
        </x-foundation::card>

        {{ $users->links() }}
    </x-foundation::page>
</x-dynamic-component>
