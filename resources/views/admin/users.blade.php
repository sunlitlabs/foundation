<x-dynamic-component :component="$layout" :title="$roles->enabled() ? __('People') : __('Users')">
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('Admin') }}
            </a>
            <x-foundation::page-header :title="$roles->enabled() ? __('People') : __('Users and system admins')" :subtitle="$roles->enabled() ? __('Everyone with an account, and which admin roles they hold. You can give and take away the roles beneath your own.') : __('System admins can manage the whole install, across every group in it.')" class="!mb-0" />
        </div>

        <form method="GET" action="{{ route('foundation.admin.users') }}" role="search" class="relative">
            <label for="foundation-user-search" class="sr-only">{{ __('Search name or email') }}</label>
            <x-foundation::input id="foundation-user-search" type="search" name="q" :value="$search" :placeholder="__('Search name or email')" class="block w-full" />
        </form>

        <x-foundation::flash bag="users" />

        @if (session('added_link'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                <p class="font-medium">{{ __('Link for them to choose a password (works once, then expires):') }}</p>
                <x-foundation::share-link class="mt-2" :url="session('added_link')" :text="__('Your :app account is ready. Choose your password here:', ['app' => config('app.name')])" />
            </div>
        @endif

        @if ($canApprove)
            <details class="rounded-xl border border-gray-200 bg-white" @if ($errors->any() && old('name') !== null) open @endif>
                <summary class="flex min-h-11 cursor-pointer items-center px-4 py-3 text-sm font-medium text-gray-800">{{ __('Add a person') }}</summary>
                <form method="POST" action="{{ route('foundation.admin.users.store') }}" class="space-y-3 border-t border-gray-100 px-4 py-4">
                    @csrf
                    <p class="text-sm text-gray-600">{{ __('Works whatever the sign-up setting is. They get a link to choose their own password.') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="add-name" class="block text-sm font-medium text-gray-700">{{ __('Name') }}</label>
                            <x-foundation::input id="add-name" name="name" :value="old('name')" required class="mt-1 block w-full" />
                            @error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="add-email" class="block text-sm font-medium text-gray-700">{{ __('Email address') }}</label>
                            <x-foundation::input id="add-email" type="email" name="email" :value="old('email')" required class="mt-1 block w-full" />
                            @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <label class="flex min-h-11 items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="send" value="1" checked class="rounded border-gray-300" />
                        {{ __('Email them the link too') }}
                    </label>
                    <x-foundation::button type="submit">{{ __('Add person') }}</x-foundation::button>
                </form>
            </details>
        @endif

        @unless ($togglable)
            <p class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">{{ __('This app decides who is a system admin with its own rule, so that is managed elsewhere.') }}</p>
        @endunless

        <x-foundation::card class="overflow-hidden">
            <ul class="divide-y divide-gray-100">
                @forelse ($users as $user)
                    @php($isAdmin = $admins->check($user))
                    @php($waiting = $approval && $user->approved_at === null && ! $isAdmin)
                    @php($isYou = $user->is(auth()->user()))
                    @php($held = collect($assigned[(string) $user->getKey()] ?? [])->map(fn ($key) => $roles->get($key))->filter())
                    @php($mine = $held->filter(fn ($role) => isset($manageable[$role->key]))->pluck('key')->all())
                    <li class="px-4 py-4 sm:px-6">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <div class="flex min-w-0 items-center gap-3 sm:flex-1">
                                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-gray-100 text-sm font-semibold text-gray-700" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $user->name, 0, 1)) }}</span>
                                <div class="min-w-0">
                                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 font-medium text-gray-900">
                                        <span class="truncate">{{ $user->name }}</span>
                                        @if ($isYou)
                                            <span class="text-xs font-normal text-gray-500">{{ __('(you)') }}</span>
                                        @endif
                                        @if ($isAdmin)
                                            <x-foundation::badge>{{ $roles->enabled() ? __($roles->get('system_admin')?->label ?? 'System Admin') : __('System admin') }}</x-foundation::badge>
                                        @endif
                                        @foreach ($held as $role)
                                            <x-foundation::badge tone="neutral">{{ __($role->label) }}</x-foundation::badge>
                                        @endforeach
                                        @if ($waiting)
                                            <x-foundation::badge tone="warning">{{ __('Waiting') }}</x-foundation::badge>
                                        @endif
                                    </p>
                                    <p class="truncate text-sm text-gray-500">{{ $user->email }}</p>
                                </div>
                            </div>
                            @if (($waiting && $canApprove) || ($canToggle && ! ($isAdmin && $isYou)))
                                <div class="flex shrink-0 flex-wrap gap-2 sm:justify-end">
                                    @if ($waiting && $canApprove)
                                        <form method="POST" action="{{ route('foundation.admin.users.approve', $user->getKey()) }}">
                                            @csrf
                                            <x-foundation::button>{{ __('Approve') }}</x-foundation::button>
                                        </form>
                                    @endif
                                    @if ($canToggle && ! ($isAdmin && $isYou))
                                        <form method="POST" action="{{ route('foundation.admin.users.admin', $user->getKey()) }}">
                                            @csrf
                                            <x-foundation::button variant="secondary" type="submit">{{ $isAdmin ? ($roles->enabled() ? __('Remove System Admin') : __('Remove system admin')) : ($roles->enabled() ? __('Make System Admin') : __('Make system admin')) }}</x-foundation::button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </div>

                        @if ($roles->enabled() && $manageable !== [] && ! $isYou)
                            <details class="group mt-3 sm:ml-[3.25rem]">
                                <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 text-sm font-medium text-gray-600 hover:text-gray-900">
                                    <span aria-hidden="true" class="transition group-open:rotate-90">›</span>{{ __('Roles') }}
                                </summary>
                                <form method="POST" action="{{ route('foundation.admin.users.roles', $user->getKey()) }}" class="mt-2 space-y-2 rounded-lg bg-gray-50 p-4">
                                    @csrf
                                    @foreach ($roles->tree() as $row)
                                        @continue(! isset($manageable[$row['role']->key]))
                                        <label class="flex min-h-11 items-start gap-3 text-sm" style="padding-left: {{ max(0, $row['depth'] - 1) * 1.25 }}rem">
                                            <input type="checkbox" name="roles[]" value="{{ $row['role']->key }}" class="mt-1 rounded border-gray-300" @checked(in_array($row['role']->key, $mine, true))>
                                            <span>
                                                <span class="font-medium text-gray-900">{{ __($row['role']->label) }}</span>
                                                @if ($row['role']->description)
                                                    <span class="block text-gray-600">{{ __($row['role']->description) }}</span>
                                                @endif
                                            </span>
                                        </label>
                                    @endforeach
                                    <x-foundation::button>{{ __('Save roles') }}</x-foundation::button>
                                </form>
                            </details>
                        @endif
                        @if ($canApprove && ! $isYou && ! $isAdmin)
                            <form method="POST" action="{{ route('foundation.admin.users.destroy', $user->getKey()) }}" class="mt-1 sm:ml-[3.25rem]" onsubmit="return confirm(@js(__('Delete :name? This cannot be undone.', ['name' => $user->name])))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="inline-flex min-h-11 items-center text-sm font-medium text-red-600 hover:text-red-800">{{ __('Delete account') }}</button>
                            </form>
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
