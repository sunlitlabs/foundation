{{-- Profile section: the apps (Claude connectors and other OAuth clients) that can act for the signed-in user. --}}
@php
    $oauthOn = \Sunlit\Foundation\Mcp\McpOAuth::enabled() && auth()->check();
    $connections = $oauthOn ? \Sunlit\Foundation\Mcp\McpOAuth::connections(auth()->id()) : collect();
@endphp
@if ($oauthOn)
<section {{ $attributes }}>
    <header>
        <h2 class="text-lg font-medium text-gray-900">{{ __('Connected apps') }}</h2>
        <p class="mt-1 text-sm text-gray-600">
            {{ __('Apps you allowed to use :app as you, such as Claude. Disconnecting one signs it out right away.', ['app' => config('app.name')]) }}
        </p>
    </header>

    @if (session('status') === 'connected-app-revoked')
        <p class="mt-4 text-sm text-green-600">{{ __('Disconnected.') }}</p>
    @endif

    @if ($connections->isEmpty())
        <p class="mt-4 text-sm text-gray-500">
            {{ __('Nothing is connected. To add :app to Claude: Settings → Connectors → Add custom connector, and enter :url.', ['app' => config('app.name'), 'url' => \Sunlit\Foundation\Mcp\McpOAuth::serverUrl() ?? \Sunlit\Foundation\Mcp\McpOAuth::serverUrl('system')]) }}
        </p>
    @else
        <ul class="mt-4 divide-y divide-gray-100">
            @foreach ($connections as $connection)
                <li class="flex items-center justify-between gap-4 py-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-gray-900">{{ $connection->client_name }}</p>
                        <p class="text-xs text-gray-500">{{ \Sunlit\Foundation\Support\Time::sentence(__('Connected :when'), \Illuminate\Support\Carbon::parse($connection->authorized_at), 'relative') }}</p>
                    </div>
                    <form method="POST" action="{{ route('foundation.connected-apps.destroy', $connection->client_id) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm font-medium text-red-600 hover:text-red-800">{{ __('Disconnect') }}</button>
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
