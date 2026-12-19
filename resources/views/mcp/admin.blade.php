<x-dynamic-component :component="$layout" :title="__('AI access')">
    <x-foundation::unsaved-changes />
    <x-foundation::page class="space-y-5">
        <div>
            <a href="{{ route('foundation.admin') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-gray-500 hover:text-gray-800">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('Admin') }}
            </a>
            <x-foundation::page-header :title="__('AI access (MCP)')" :subtitle="__('Let AI agents such as Claude and ChatGPT read and work with :app.', ['app' => config('app.name')])" class="!mb-0" />
        </div>

        <x-foundation::card class="p-4 sm:p-6">
            <form x-data x-unsaved method="POST" action="{{ route('foundation.admin.mcp.update') }}" class="space-y-5">
                @csrf

                @php
                    $switches = [
                        ['personal', __('Personal access'), __('Everyone with an account can connect an agent and use :app as themselves: the same things they can do on screen, nothing for admins.', ['app' => config('app.name')]), $personal, $personalUrl, $personalUrl === null ? __('This app has no personal tools yet.') : null],
                        ['system', __('System access'), __('System admins can run the site from an agent: settings, people, invitations and other admin tools. It has its own address.'), $system, $systemUrl, null],
                        ['oauth', __('Sign-in for Claude and ChatGPT'), __('Agents connect by signing in (OAuth) instead of a pasted token. Claude on the web and phone needs this.'), $signIn, null, $signIn && $insecure ? __('This site\'s address is not https, so Claude cannot connect to it yet.') : null],
                    ];
                @endphp

                <ul class="divide-y divide-gray-100">
                    @foreach ($switches as [$name, $label, $help, $on, $url, $note])
                        @php($unavailable = $name === 'personal' && $personalUrl === null)
                        <li class="py-4 first:pt-0">
                            <label class="flex items-start gap-3 {{ $unavailable ? 'opacity-60' : 'cursor-pointer' }}">
                                <input type="checkbox" name="{{ $name }}" value="1" @checked($on && ! $unavailable) @disabled($unavailable)
                                       class="mt-0.5 h-5 w-5 rounded border-gray-300" style="accent-color: var(--foundation-accent, #111827); color: var(--foundation-accent, #111827)">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-medium text-gray-900">{{ $label }}</span>
                                    <span class="block text-sm text-gray-600">{{ $help }}</span>
                                    @if ($note)
                                        <span class="mt-1 block text-sm text-amber-700">{{ $note }}</span>
                                    @endif
                                </span>
                            </label>
                            @if ($url && $on)
                                <div class="mt-2 flex items-center gap-2 ps-8" x-data="{ copied: false }">
                                    <code x-ref="url" class="min-w-0 flex-1 break-all rounded-lg bg-gray-100 px-3 py-2 font-mono text-xs text-gray-900">{{ $url }}</code>
                                    <x-foundation::button type="button" variant="secondary" x-on:click="navigator.clipboard.writeText($refs.url.innerText); copied = true">
                                        <span x-show="! copied">{{ __('Copy') }}</span><span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                                    </x-foundation::button>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <div class="flex flex-wrap items-center gap-4">
                    <x-foundation::button>{{ __('Save') }}</x-foundation::button>
                    @if ($connectedApps)
                        <a href="{{ route('foundation.connected-apps.admin') }}" class="text-sm font-medium text-gray-600 underline decoration-gray-300 underline-offset-2 hover:decoration-gray-500">{{ __('Connected apps') }}</a>
                    @endif
                </div>
            </form>
        </x-foundation::card>

        @if ($tokens)
            <x-foundation::card class="p-4 sm:p-6">
                <x-foundation::access-tokens :endpoint="$personal && $personalUrl ? $personalUrl : $systemUrl" :title="__('Your tokens')" />
            </x-foundation::card>
        @endif

        @foreach ([[$personal ? $personalUrl : null, __('Connect an agent: personal'), config('app.name')], [$system ? $systemUrl : null, __('Connect an agent: system'), config('app.name').' Admin']] as [$url, $title, $name])
            @if ($url)
                <x-foundation::card class="overflow-hidden">
                    <div class="px-4 pt-4 sm:px-6 sm:pt-6">
                        <h2 class="text-lg font-medium text-gray-900">{{ $title }}</h2>
                        <p class="mt-1 text-sm text-gray-600">{{ $oauth ? __('Claude and ChatGPT sign in with your account. The others use a token from above.') : __('Each of these uses a token from above.') }}</p>
                    </div>
                    <x-foundation::mcp-connect :url="$url" :oauth="$oauth" :name="$name" class="mt-2" />
                </x-foundation::card>
            @endif
        @endforeach
    </x-foundation::page>
</x-dynamic-component>
