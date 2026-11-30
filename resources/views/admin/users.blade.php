<x-dynamic-component :component="$layout" :title="__('Users')">
    <div class="py-12">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-sm"><a href="{{ route('foundation.admin') }}" class="text-gray-500 hover:text-gray-700">{{ __('System') }}</a></p>
                    <h1 class="text-xl font-semibold leading-tight text-gray-800">{{ __('Users and system admins') }}</h1>
                    <p class="mt-1 text-sm text-gray-600">{{ __('System admins can manage the whole install, across every group in it.') }}</p>
                </div>
                <form method="GET" action="{{ route('foundation.admin.users') }}" class="w-full sm:w-72" role="search">
                    <label for="foundation-user-search" class="sr-only">{{ __('Search name or email') }}</label>
                    <input id="foundation-user-search" type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search name or email') }}"
                           class="min-h-11 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                </form>
            </div>

            @if (session('status'))
                <p class="rounded-md bg-green-50 px-4 py-3 text-sm text-green-800" role="status">{{ session('status') }}</p>
            @endif
            @error('users')
                <p class="rounded-md bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ $message }}</p>
            @enderror
            @unless ($canToggle)
                <p class="rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-600">{{ __('This app decides who is a system admin with its own rule, so it is managed elsewhere.') }}</p>
            @endunless

            <ul @class(['card' => $layout === 'foundation::layout', 'divide-y divide-gray-100 bg-white shadow sm:rounded-lg'])>
                @forelse ($users as $user)
                    @php($isAdmin = $admins->check($user))
                    @php($waiting = $approval && $user->approved_at === null && ! $isAdmin)
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium text-gray-900">
                                {{ $user->name }}
                                @if ($isAdmin)
                                    <span class="ms-1 rounded bg-indigo-50 px-1.5 py-0.5 text-xs font-medium text-indigo-700">{{ __('System admin') }}</span>
                                @endif
                                @if ($waiting)
                                    <span class="ms-1 rounded bg-amber-50 px-1.5 py-0.5 text-xs font-medium text-amber-800">{{ __('Waiting') }}</span>
                                @endif
                                @if ($user->is(auth()->user()))
                                    <span class="ms-1 text-xs font-normal text-gray-500">{{ __('(you)') }}</span>
                                @endif
                            </p>
                            <p class="truncate text-sm text-gray-500">{{ $user->email }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @if ($waiting)
                                <form method="POST" action="{{ route('foundation.admin.users.approve', $user->getKey()) }}">
                                    @csrf
                                    <x-foundation::button>{{ __('Approve') }}</x-foundation::button>
                                </form>
                            @endif
                            @if ($canToggle && ! ($isAdmin && $user->is(auth()->user())))
                                <form method="POST" action="{{ route('foundation.admin.users.admin', $user->getKey()) }}">
                                    @csrf
                                    <x-foundation::button variant="secondary" type="submit">{{ $isAdmin ? __('Remove system admin') : __('Make system admin') }}</x-foundation::button>
                                </form>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-sm text-gray-500">{{ $search !== '' ? __('No users match that search.') : __('No users yet.') }}</li>
                @endforelse
            </ul>

            {{ $users->links() }}
        </div>
    </div>
</x-dynamic-component>
