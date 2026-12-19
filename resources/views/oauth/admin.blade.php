@php($layout = \Sunlit\Foundation\Http\Controllers\SystemAdminController::layout())
<x-dynamic-component :component="$layout" :title="__('Connected apps')">
    <div class="py-12">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <h1 class="text-xl font-semibold leading-tight text-gray-800">{{ __('Connected apps') }}</h1>
            @if (session('status') === 'connected-app-revoked')
                <p class="text-sm text-green-600">{{ __('Disconnected.') }}</p>
            @elseif (session('status') === 'connected-app-blocked')
                <p class="text-sm text-green-600">{{ __('Blocked. The app was signed out for everyone and can no longer connect.') }}</p>
            @endif

            <section @class(['card' => $layout === 'foundation::layout', 'bg-white p-4 shadow sm:rounded-lg sm:p-8'])>
                <h2 class="text-lg font-medium text-gray-900">{{ __('Connections') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('Each person and the apps they allowed to act for them.') }}</p>

                @if ($connections->isEmpty())
                    <p class="mt-4 text-sm text-gray-500">{{ __('Nobody has connected an app yet.') }}</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="text-xs uppercase text-gray-500">
                                <tr><th class="py-2 pe-4">{{ __('Person') }}</th><th class="py-2 pe-4">{{ __('App') }}</th><th class="py-2 pe-4">{{ __('Connected') }}</th><th></th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($connections as $connection)
                                    <tr>
                                        <td class="py-2 pe-4 text-gray-900">
                                            {{ $connection->user->name ?? '#'.$connection->user_id }}
                                            @if ($connection->user?->email)
                                                <span class="block text-xs text-gray-500">{{ $connection->user->email }}</span>
                                            @endif
                                        </td>
                                        <td class="py-2 pe-4 text-gray-900">{{ $connection->client_name }}</td>
                                        <td class="py-2 pe-4 text-gray-500"><x-foundation::time :value="\Illuminate\Support\Carbon::parse($connection->authorized_at)" format="relative" /></td>
                                        <td class="py-2 text-end">
                                            <form method="POST" action="{{ route('foundation.connected-apps.admin.revoke', [$connection->client_id, $connection->user_id]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-sm font-medium text-red-600 hover:text-red-800">{{ __('Disconnect') }}</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section @class(['card' => $layout === 'foundation::layout', 'bg-white p-4 shadow sm:rounded-lg sm:p-8'])>
                <h2 class="text-lg font-medium text-gray-900">{{ __('Registered apps') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('Apps register themselves the first time someone connects. Blocking one signs it out for everyone and refuses new sign-ins.') }}</p>

                @if ($clients->isEmpty())
                    <p class="mt-4 text-sm text-gray-500">{{ __('No apps have registered.') }}</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="text-xs uppercase text-gray-500">
                                <tr><th class="py-2 pe-4">{{ __('App') }}</th><th class="py-2 pe-4">{{ __('Redirects to') }}</th><th class="py-2 pe-4">{{ __('Active tokens') }}</th><th class="py-2 pe-4">{{ __('Registered') }}</th><th></th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($clients as $client)
                                    <tr>
                                        <td class="py-2 pe-4 text-gray-900">{{ $client->name }}</td>
                                        <td class="py-2 pe-4 text-gray-500">{{ collect($client->redirect_uris)->map(fn ($u) => parse_url($u, PHP_URL_HOST))->unique()->implode(', ') }}</td>
                                        <td class="py-2 pe-4 text-gray-500">{{ $client->active_tokens_count }}</td>
                                        <td class="py-2 pe-4 text-gray-500"><x-foundation::time :value="$client->created_at" format="relative" /></td>
                                        <td class="py-2 text-end">
                                            @if ($client->revoked)
                                                <span class="text-xs text-gray-500">{{ __('Blocked') }}</span>
                                            @else
                                                <form method="POST" action="{{ route('foundation.connected-apps.admin.block', $client->getKey()) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-sm font-medium text-red-600 hover:text-red-800">{{ __('Block') }}</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-dynamic-component>
