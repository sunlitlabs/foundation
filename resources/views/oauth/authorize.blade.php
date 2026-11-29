@php
    $redirectHost = parse_url((string) $request->query('redirect_uri', ''), PHP_URL_HOST);
    $layout = \Sunlit\Foundation\Mcp\McpOAuth::layout('guest');
@endphp
<x-dynamic-component :component="$layout" :title="__('Authorize :app', ['app' => $client->name])">
    <div @class(['card' => $layout === 'foundation::layout'])>
        <h1 class="text-lg font-medium text-gray-900">
            {{ __('Authorize :client to access your account?', ['client' => $client->name]) }}
        </h1>

        <p class="mt-2 text-sm text-gray-600">
            {{ __(':client wants to use :app as you, through its MCP connector.', ['client' => $client->name, 'app' => config('app.name')]) }}
            @if ($redirectHost)
                {{ __('You will be sent back to :host.', ['host' => $redirectHost]) }}
            @endif
        </p>

        @if (count($scopes) > 0)
            <p class="mt-4 text-sm font-medium text-gray-900">{{ __('It will be able to:') }}</p>
            <ul class="mt-1 list-disc ps-5 text-sm text-gray-600">
                @foreach ($scopes as $scope)
                    <li>{{ $scope->id === \Sunlit\Foundation\Mcp\McpOAuth::SCOPE ? __('Use the :app tools you can use, as you', ['app' => config('app.name')]) : $scope->description }}</li>
                @endforeach
            </ul>
        @endif

        <p class="muted mt-4 text-sm text-gray-600">
            {{ __('Signed in as :name (:email).', ['name' => $user->name ?? '', 'email' => $user->email ?? '']) }}
            {{ __('You can disconnect it at any time from your profile.') }}
        </p>

        <div class="mt-6 flex items-center justify-end gap-3">
            <form method="POST" action="{{ route('passport.authorizations.deny') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                    {{ __('Cancel') }}
                </button>
            </form>

            <form method="POST" action="{{ route('passport.authorizations.approve') }}">
                @csrf
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" class="inline-flex items-center rounded-md border border-transparent bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                    {{ __('Authorize') }}
                </button>
            </form>
        </div>
    </div>
</x-dynamic-component>
