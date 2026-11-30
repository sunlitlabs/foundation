<x-dynamic-component :component="$layout" :title="__('AI access')">
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('System') }}
            </a>
            <x-foundation::page-header :title="__('AI access (MCP)')" :subtitle="__('Let AI agents such as Claude and ChatGPT read and work with :app through its MCP server.', ['app' => config('app.name')])" class="!mb-0" />
        </div>

        @if (! $url)
            <x-foundation::card class="p-4 sm:p-6">
                <p class="text-sm text-gray-700">{{ __('This app has no MCP server yet. Register one in routes/ai.php with Sunlit\Foundation\Foundation::mcp(\'/mcp\', YourServer::class).') }}</p>
            </x-foundation::card>
        @else
            <x-foundation::card class="p-4 sm:p-6">
                <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-3">
                    <div class="sm:col-span-3" x-data="{ copied: false }">
                        <dt class="text-gray-500">{{ __('Server address') }}</dt>
                        <dd class="mt-1 flex items-center gap-2">
                            <code x-ref="url" class="min-w-0 flex-1 break-all rounded-lg bg-gray-100 px-3 py-2 font-mono text-gray-900">{{ $url }}</code>
                            <x-foundation::button variant="secondary" x-on:click="navigator.clipboard.writeText($refs.url.innerText); copied = true">
                                <span x-show="! copied">{{ __('Copy') }}</span><span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                            </x-foundation::button>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('Who can use it') }}</dt>
                        <dd class="mt-1 font-medium text-gray-900">{{ $access === 'users' ? __('Everyone with an account, as themselves') : __('System admins only') }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('Sign-in for Claude and ChatGPT (OAuth)') }}</dt>
                        <dd class="mt-1 font-medium text-gray-900">
                            @if ($oauth)
                                {{ __('On') }}
                            @else
                                {{ __('Off') }}
                                <span class="block text-xs font-normal text-gray-500">{{ $oauthAvailable ? __('Set MCP_OAUTH=true to turn it on.') : __('Install laravel/passport and set MCP_OAUTH=true.') }}</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('Connected apps') }}</dt>
                        <dd class="mt-1 font-medium text-gray-900">
                            @if ($connectedApps)
                                <a href="{{ route('foundation.connected-apps.admin') }}" class="underline decoration-gray-300 underline-offset-2 hover:decoration-gray-500">{{ __('See and block them') }}</a>
                            @else
                                {{ __('Needs OAuth') }}
                            @endif
                        </dd>
                    </div>
                </dl>
                <p class="mt-4 text-xs text-gray-500">{{ __('Who can use it is set by foundation.mcp.access ("admins" or "users").') }}</p>
            </x-foundation::card>

            @if ($tokens)
                <x-foundation::card class="p-4 sm:p-6">
                    <x-foundation::access-tokens :endpoint="$url" :title="__('Your tokens')" />
                </x-foundation::card>
            @endif

            <x-foundation::card class="overflow-hidden">
                <div class="px-4 pt-4 sm:px-6 sm:pt-6">
                    <h2 class="text-lg font-medium text-gray-900">{{ __('Connect an AI agent') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ $oauth ? __('Claude and ChatGPT sign in with your account. The others use a token from above.') : __('Each of these uses a token from above.') }}</p>
                </div>
                <x-foundation::mcp-connect :url="$url" :oauth="$oauth" class="mt-2" />
            </x-foundation::card>
        @endif
    </x-foundation::page>
</x-dynamic-component>
