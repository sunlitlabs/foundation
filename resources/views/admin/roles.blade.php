<x-dynamic-component :component="$layout" :title="__('Roles')">
    <x-foundation::unsaved-changes />
    <x-foundation::page class="space-y-5">
        <div>
            <x-foundation::page-header :title="__('Roles')" :subtitle="__('Each role reports to the one above it, holds everything the roles beneath it hold, and can give and take away the roles beneath it.')" class="!mb-0" />
        </div>

        <x-foundation::flash bag="roles" />

        <x-foundation::card class="overflow-hidden">
            <ul class="divide-y divide-gray-100">
                @foreach ($tree as $row)
                    @php($role = $row['role'])
                    @php($holders = $roles->holders($role->key))
                    {{-- Indented by depth with classes, not a style attribute, so a strict CSP allows it. --}}
                    <li class="py-4 pr-4 sm:pr-6 {{ ['pl-4', 'pl-10', 'pl-16', 'pl-[5.5rem]', 'pl-28', 'pl-[8.5rem]', 'pl-40'][min($row['depth'], 6)] }}">
                        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                            <h2 class="font-semibold text-gray-900">{{ __($role->label) }}</h2>
                            @if ($role->custom)
                                <x-foundation::badge tone="neutral">{{ __('Custom') }}</x-foundation::badge>
                            @elseif ($role->overridden)
                                <x-foundation::badge tone="neutral">{{ __('Edited') }}</x-foundation::badge>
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

                        @php($locked = $role->key === \Sunlit\Foundation\Admin\AdminRoles::SYSTEM_ADMIN)
                        <details class="group mt-3">
                            <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 text-sm font-medium text-gray-600 hover:text-gray-900">
                                <span aria-hidden="true" class="transition group-open:rotate-90">›</span>{{ __('Change this role') }}
                            </summary>
                            <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.roles.update', $role->key) }}" class="mt-2 space-y-4 rounded-lg bg-gray-50 p-4">
                                @csrf
                                @method('PUT')
                                @include('foundation::admin.partials.role-fields', ['role' => $role, 'tree' => $tree, 'catalog' => $catalog, 'roles' => $roles, 'prefix' => $role->key.'-', 'locked' => $locked])
                                <x-foundation::button>{{ __('Save') }}</x-foundation::button>
                            </form>
                            <div class="mt-2 flex flex-wrap gap-x-5">
                                @if ($role->overridden)
                                    <form method="POST" action="{{ route('foundation.admin.roles.reset', $role->key) }}">
                                        @csrf
                                        <button type="submit" class="min-h-11 text-sm text-gray-700 underline hover:text-gray-900">{{ __('Put back how it came') }}</button>
                                    </form>
                                @endif
                                @unless ($locked)
                                    <form method="POST" action="{{ route('foundation.admin.roles.destroy', $role->key) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="min-h-11 text-sm text-red-700 underline hover:text-red-900">{{ $role->custom ? __('Delete this role') : __('Remove this role') }}</button>
                                    </form>
                                @endunless
                            </div>
                        </details>
                    </li>
                @endforeach
            </ul>
        </x-foundation::card>

        @if ($removed !== [])
            <x-foundation::card class="p-4 sm:p-6">
                <h2 class="text-base font-semibold text-gray-900">{{ __('Removed roles') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($removed as $gone)
                        <li class="flex items-center justify-between gap-3 py-1">
                            <span class="text-sm text-gray-800">{{ __($gone->label) }}</span>
                            <form method="POST" action="{{ route('foundation.admin.roles.reset', $gone->key) }}">
                                @csrf
                                <button type="submit" class="min-h-11 text-sm text-gray-700 underline hover:text-gray-900">{{ __('Bring back') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </x-foundation::card>
        @endif

        <x-foundation::card class="p-4 sm:p-6">
            <h2 class="text-base font-semibold text-gray-900">{{ __('Add a role') }}</h2>
            <p class="mt-0.5 text-sm text-gray-600">{{ __('For a branch of its own, like a technical support manager. It holds what you tick here plus whatever the roles beneath it hold.') }}</p>
            <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.roles.store') }}" class="mt-4 space-y-4">
                @csrf
                @include('foundation::admin.partials.role-fields', ['role' => null, 'tree' => $tree, 'catalog' => $catalog, 'roles' => $roles, 'prefix' => 'new-'])
                <x-foundation::button>{{ __('Add role') }}</x-foundation::button>
            </form>
        </x-foundation::card>
    </x-foundation::page>
</x-dynamic-component>
