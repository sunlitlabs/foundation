{{-- Profile section: the apps (Claude connectors and other OAuth clients) that can act for the signed-in user. --}}
@php
    $oauthOn = \Sunlit\Foundation\Mcp\McpOAuth::enabled() && auth()->check();
    $connections = $oauthOn ? \Sunlit\Foundation\Mcp\McpOAuth::connections(auth()->id()) : collect();
@endphp
@if ($oauthOn)
<x-foundation::actions-script />
<section {{ $attributes }}>
    <header>
        <h2 class="text-base font-semibold text-gray-900">{{ __('Connected apps') }}</h2>
        <p class="mt-1 text-sm text-gray-600">
            {{ __('Apps you allowed to use :app as you, such as Claude. Disconnecting one signs it out right away.', ['app' => config('app.name')]) }}
        </p>
    </header>

    @if (session('status') === 'connected-app-revoked')
        <p class="mt-4 text-sm text-green-700">{{ __('Disconnected.') }}</p>
    @endif

    @if ($connections->isEmpty())
        <p class="mt-4 text-sm text-gray-600">
            {{ __('Nothing is connected. To add :app to Claude: Settings → Connectors → Add custom connector, and enter :url.', ['app' => config('app.name'), 'url' => \Sunlit\Foundation\Mcp\McpOAuth::serverUrl() ?? \Sunlit\Foundation\Mcp\McpOAuth::serverUrl('system')]) }}
        </p>
    @else
        <ul class="mt-4 divide-y divide-gray-100">
            @foreach ($connections as $connection)
                <li class="flex items-center justify-between gap-4 py-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-gray-900">{{ $connection->client_name }}</p>
                        <p class="text-sm text-gray-600">{{ \Sunlit\Foundation\Support\Time::sentence(__('Connected :when'), \Illuminate\Support\Carbon::parse($connection->authorized_at), 'relative') }}</p>
                    </div>
                    <form method="POST" action="{{ route('foundation.connected-apps.destroy', $connection->client_id) }}" data-foundation-confirm="{{ __('Disconnect :app?', ['app' => $connection->client_name]) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="min-h-11 shrink-0 px-2 text-sm font-medium text-red-700 hover:text-red-900">{{ __('Disconnect') }}</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
</section>
@once('foundation-time-script')
<x-foundation::time-script :nonce="\Illuminate\Support\Facades\Vite::cspNonce()" />
@endonce
@endif
