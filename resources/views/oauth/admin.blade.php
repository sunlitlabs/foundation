@php($layout = \Sunlit\Foundation\Http\Controllers\SystemAdminController::layout())
<x-dynamic-component :component="$layout" :title="__('Connected apps')">
    <x-foundation::page class="space-y-5">
        <x-foundation::page-header :title="__('Connected apps')" class="!mb-0" />
        @if (session('status') === 'connected-app-revoked')
            <p class="text-sm text-green-700">{{ __('Disconnected.') }}</p>
        @elseif (session('status') === 'connected-app-blocked')
            <p class="text-sm text-green-700">{{ __('Blocked. The app was signed out for everyone and can no longer connect.') }}</p>
        @endif

            <x-foundation::card class="p-4 sm:p-6">
                <h2 class="text-base font-semibold text-gray-900">{{ __('Connections') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('Each person and the apps they allowed to act for them.') }}</p>

                @if ($connections->isEmpty())
                    <p class="mt-4 text-sm text-gray-600">{{ __('Nobody has connected an app yet.') }}</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="text-sm text-gray-600">
                                <tr><th class="py-2 pe-4">{{ __('Person') }}</th><th class="py-2 pe-4">{{ __('App') }}</th><th class="py-2 pe-4">{{ __('Connected') }}</th><th></th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($connections as $connection)
                                    <tr>
                                        <td class="py-2 pe-4 text-gray-900">
                                            {{ $connection->user->name ?? '#'.$connection->user_id }}
                                            @if ($connection->user?->email)
                                                <span class="block text-sm text-gray-600">{{ $connection->user->email }}</span>
                                            @endif
                                        </td>
                                        <td class="py-2 pe-4 text-gray-900">{{ $connection->client_name }}</td>
                                        <td class="py-2 pe-4 text-gray-600"><x-foundation::time :value="\Illuminate\Support\Carbon::parse($connection->authorized_at)" format="relative" /></td>
                                        <td class="py-2 text-end">
                                            <form method="POST" action="{{ route('foundation.connected-apps.admin.revoke', [$connection->client_id, $connection->user_id]) }}" data-foundation-confirm="{{ __('Disconnect :app for :name? It is signed out right away.', ['app' => $connection->client_name, 'name' => $connection->user->name ?? '#'.$connection->user_id]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="min-h-11 min-w-11 px-2 text-sm font-medium text-red-700 hover:text-red-900">{{ __('Disconnect') }}</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-foundation::card>

            <x-foundation::card class="p-4 sm:p-6">
                <h2 class="text-base font-semibold text-gray-900">{{ __('Registered apps') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('Apps register themselves the first time someone connects. Blocking one signs it out for everyone and refuses new sign-ins.') }}</p>

                @if ($clients->isEmpty())
                    <p class="mt-4 text-sm text-gray-600">{{ __('No apps have registered.') }}</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="text-sm text-gray-600">
                                <tr><th class="py-2 pe-4">{{ __('App') }}</th><th class="py-2 pe-4">{{ __('Redirects to') }}</th><th class="py-2 pe-4">{{ __('Active tokens') }}</th><th class="py-2 pe-4">{{ __('Registered') }}</th><th></th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($clients as $client)
                                    <tr>
                                        <td class="py-2 pe-4 text-gray-900">{{ $client->name }}</td>
                                        <td class="py-2 pe-4 text-gray-600">{{ collect($client->redirect_uris)->map(fn ($u) => parse_url($u, PHP_URL_HOST))->unique()->implode(', ') }}</td>
                                        <td class="py-2 pe-4 text-gray-600">{{ $client->active_tokens_count }}</td>
                                        <td class="py-2 pe-4 text-gray-600"><x-foundation::time :value="$client->created_at" format="relative" /></td>
                                        <td class="py-2 text-end">
                                            @if ($client->revoked)
                                                <span class="text-sm text-gray-600">{{ __('Blocked') }}</span>
                                            @else
                                                <form method="POST" action="{{ route('foundation.connected-apps.admin.block', $client->getKey()) }}" data-foundation-confirm="{{ __('Block :app for everyone? Everyone is signed out of it and it cannot connect again.', ['app' => $client->name]) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="min-h-11 min-w-11 px-2 text-sm font-medium text-red-700 hover:text-red-900">{{ __('Block') }}</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-foundation::card>
    </x-foundation::page>
</x-dynamic-component>
