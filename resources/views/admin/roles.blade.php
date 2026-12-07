<x-dynamic-component :component="$layout" :title="__('Roles')">
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('Admin') }}
            </a>
            <x-foundation::page-header :title="__('Roles')" :subtitle="__('Each role reports to the one above it, holds everything the roles beneath it hold, and can give and take away the roles beneath it.')" class="!mb-0" />
        </div>

        <x-foundation::flash bag="roles" />

        <x-foundation::card class="overflow-hidden">
            <ul class="divide-y divide-gray-100">
                @foreach ($tree as $row)
                    @php($role = $row['role'])
                    @php($holders = $roles->holders($role->key))
                    <li class="px-4 py-4 sm:px-6" style="padding-left: calc(1rem + {{ $row['depth'] * 1.5 }}rem)">
                        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                            <h2 class="font-semibold text-gray-900">{{ __($role->label) }}</h2>
                            @if ($role->custom)
                                <x-foundation::badge tone="neutral">{{ __('Custom') }}</x-foundation::badge>
                            @endif
                            <span class="text-sm text-gray-500">{{ trans_choice(':count person|:count people', $holders) }}</span>
                        </div>
                        @if ($role->description)
                            <p class="mt-0.5 text-sm text-gray-600">{{ __($role->description) }}</p>
                        @endif
                        <p class="mt-2 flex flex-wrap gap-1.5 text-xs">
                            @forelse ($role->abilities as $ability)
                                <span class="rounded bg-gray-100 px-1.5 py-0.5 text-gray-700">{{ $roles->abilityLabel($ability) }}</span>
                            @empty
                                <span class="text-gray-500">{{ __('Nothing of its own; only what the roles beneath it hold.') }}</span>
                            @endforelse
                        </p>

                        @if ($role->custom)
                            <details class="group mt-3">
                                <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 text-sm font-medium text-gray-600 hover:text-gray-900">
                                    <span aria-hidden="true" class="transition group-open:rotate-90">›</span>{{ __('Change this role') }}
                                </summary>
                                <form method="POST" action="{{ route('foundation.admin.roles.update', $role->key) }}" class="mt-2 space-y-4 rounded-lg bg-gray-50 p-4">
                                    @csrf
                                    @method('PUT')
                                    @include('foundation::admin.partials.role-fields', ['role' => $role, 'tree' => $tree, 'catalog' => $catalog, 'roles' => $roles, 'prefix' => $role->key.'-'])
                                    <x-foundation::button>{{ __('Save') }}</x-foundation::button>
                                </form>
                                <form method="POST" action="{{ route('foundation.admin.roles.destroy', $role->key) }}" class="mt-2">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="min-h-11 text-sm text-red-700 underline hover:text-red-900">{{ __('Delete this role') }}</button>
                                </form>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-foundation::card>

        <x-foundation::card class="p-4 sm:p-6">
            <h2 class="text-base font-semibold text-gray-900">{{ __('Add a role') }}</h2>
            <p class="mt-0.5 text-sm text-gray-600">{{ __('For a branch of its own, like a technical support manager. It holds what you tick here plus whatever the roles beneath it hold.') }}</p>
            <form method="POST" action="{{ route('foundation.admin.roles.store') }}" class="mt-4 space-y-4">
                @csrf
                @include('foundation::admin.partials.role-fields', ['role' => null, 'tree' => $tree, 'catalog' => $catalog, 'roles' => $roles, 'prefix' => 'new-'])
                <x-foundation::button>{{ __('Add role') }}</x-foundation::button>
            </form>
        </x-foundation::card>
    </x-foundation::page>
</x-dynamic-component>
