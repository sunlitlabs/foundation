@props(['url' => null, 'oauth' => null, 'token' => null, 'name' => null])

{{--
    How to connect common AI agents to this app's MCP server, with copy-paste steps filled in with
    the real address. Used on System admin > AI access; apps that offer MCP elsewhere (a profile
    page) can use it there. A token just created (flashed by the access-tokens form) is filled into
    the snippets; otherwise they say YOUR_TOKEN.
--}}
@php
    $url ??= \Sunlit\Foundation\Mcp\McpOAuth::serverUrl();
    $oauth ??= \Sunlit\Foundation\Mcp\McpOAuth::enabled();
    $token ??= session('foundation.access_token') ?: 'YOUR_TOKEN';
    $name ??= (string) config('app.name');
    $slug = \Illuminate\Support\Str::slug($name) ?: 'app';
    $env = strtoupper(str_replace('-', '_', $slug)).'_TOKEN';
    $json = fn (array $data) => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $bearer = 'Bearer '.$token;

    $agents = [
        [
            'key' => 'claude',
            'title' => __('Claude (claude.ai, desktop and mobile)'),
            'needs' => 'oauth',
            'steps' => [
                __('In Claude, open Settings, then Connectors, and choose Add custom connector.'),
                __('Name it :name and paste the server address below. Leave the advanced settings empty.', ['name' => $name]),
                __('Choose Connect, sign in to :name and choose Authorize. The connector then works in Claude on the web, the desktop app and the mobile apps.', ['name' => $name]),
                __('On Team and Enterprise plans an owner adds the connector for the organisation first.'),
            ],
            'snippets' => [[__('Server address'), $url]],
        ],
        [
            'key' => 'claude-code',
            'title' => __('Claude Code'),
            'needs' => null,
            'steps' => $oauth
                ? [__('Add the server, then run /mcp inside Claude Code and choose Authenticate to sign in.'), __('Or use a token instead of signing in (second command).')]
                : [__('Add the server with a token (create one above).')],
            'snippets' => array_values(array_filter([
                $oauth ? [__('Sign in with your account'), "claude mcp add --transport http {$slug} {$url}"] : null,
                [__('With a token'), "claude mcp add --transport http {$slug} {$url} --header \"Authorization: {$bearer}\""],
            ])),
        ],
        [
            'key' => 'chatgpt',
            'title' => __('ChatGPT'),
            'needs' => 'oauth',
            'steps' => [
                __('In ChatGPT, open Settings, then Apps & Connectors, then Advanced settings, and turn on Developer mode.'),
                __('Create a connector: name it :name, paste the server address and choose OAuth for authentication.', ['name' => $name]),
                __('Sign in to :name and authorize when asked. Which ChatGPT plans offer custom connectors changes over time.', ['name' => $name]),
            ],
            'snippets' => [[__('Server address'), $url]],
        ],
        [
            'key' => 'codex',
            'title' => __('Codex CLI'),
            'needs' => null,
            'steps' => [__('Add this to ~/.codex/config.toml, and set the token in your shell (create one above).')],
            'snippets' => [
                ['~/.codex/config.toml', "[mcp_servers.{$slug}]\nurl = \"{$url}\"\nbearer_token_env_var = \"{$env}\""],
                [__('Shell'), "export {$env}=\"{$token}\""],
            ],
        ],
        [
            'key' => 'cursor',
            'title' => __('Cursor'),
            'needs' => null,
            'steps' => [__('Add this to ~/.cursor/mcp.json (or .cursor/mcp.json in a project).')],
            'snippets' => [['mcp.json', $json(['mcpServers' => [$slug => ['url' => $url, 'headers' => ['Authorization' => $bearer]]]])]],
        ],
        [
            'key' => 'vscode',
            'title' => __('VS Code (Copilot agent mode)'),
            'needs' => null,
            'steps' => [__('Add this to .vscode/mcp.json. VS Code asks for the token the first time and stores it securely.')],
            'snippets' => [['.vscode/mcp.json', $json([
                'servers' => [$slug => ['type' => 'http', 'url' => $url, 'headers' => ['Authorization' => 'Bearer ${input:'.$slug.'-token}']]],
                'inputs' => [['type' => 'promptString', 'id' => $slug.'-token', 'description' => $name.' token', 'password' => true]],
            ])]],
        ],
        [
            'key' => 'gemini',
            'title' => __('Gemini CLI'),
            'needs' => null,
            'steps' => [__('Add this to ~/.gemini/settings.json.')],
            'snippets' => [['settings.json', $json(['mcpServers' => [$slug => ['httpUrl' => $url, 'headers' => ['Authorization' => $bearer]]]])]],
        ],
        [
            'key' => 'other',
            'title' => __('Any other MCP client'),
            'needs' => null,
            'steps' => [__('Use the Streamable HTTP transport with the server address, and send the token in the Authorization header.')],
            'snippets' => [[__('Server address'), $url], [__('Header'), 'Authorization: '.$bearer]],
        ],
    ];
    $openKey = collect($agents)->first(fn ($a) => $a['needs'] !== 'oauth' || $oauth)['key'] ?? null;
@endphp
@if ($url)
<div {{ $attributes->merge(['class' => 'divide-y divide-gray-100']) }}>
    @foreach ($agents as $agent)
        @php($blocked = $agent['needs'] === 'oauth' && ! $oauth)
        <details class="group" @if ($agent['key'] === $openKey) open @endif>
            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 font-medium text-gray-900 sm:px-6 [&::-webkit-details-marker]:hidden">
                <span>{{ $agent['title'] }}</span>
                <span class="flex shrink-0 items-center gap-2 whitespace-nowrap">
                    @if ($blocked)
                        <x-foundation::badge tone="warning">{{ __('Needs OAuth') }}</x-foundation::badge>
                    @elseif ($agent['needs'] === 'oauth')
                        <x-foundation::badge tone="neutral">{{ __('Sign in') }}</x-foundation::badge>
                    @endif
                    <svg class="h-4 w-4 shrink-0 text-gray-400 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.2 7.2a1 1 0 0 1 1.4 0L10 10.6l3.4-3.4a1 1 0 1 1 1.4 1.4l-4.1 4.1a1 1 0 0 1-1.4 0L5.2 8.6a1 1 0 0 1 0-1.4Z" clip-rule="evenodd"/></svg>
                </span>
            </summary>
            <div class="space-y-3 px-4 pb-5 text-sm text-gray-700 sm:px-6">
                @if ($blocked)
                    <p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-amber-900">
                        @if (app(\Sunlit\Foundation\Admin\Admins::class)->check(auth()->user()))
                            {{ __(':agent signs in with OAuth, which is switched off. Turn on sign-in in Admin → AI access, or use a client that takes a token.', ['agent' => $agent['title']]) }}
                        @else
                            {{ __(':agent needs sign-in for AI apps, which this site has not turned on yet. Ask the site admin, or use one of the agents below that takes a token.', ['agent' => $agent['title']]) }}
                        @endif
                    </p>
                @endif
                <ol class="list-decimal space-y-1 ps-5">
                    @foreach ($agent['steps'] as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
                @foreach ($agent['snippets'] as [$label, $text])
                    <div x-data="{ copied: false }" class="space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium text-gray-700">{{ $label }}</span>
                            <button type="button" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded px-3 text-sm font-medium text-gray-700 hover:bg-gray-100 hover:text-gray-900"
                                    x-on:click="navigator.clipboard.writeText($refs.code.innerText); copied = true; setTimeout(() => copied = false, 2000)">
                                <span x-show="! copied">{{ __('Copy') }}</span><span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                            </button>
                        </div>
                        <pre class="whitespace-pre-wrap break-all rounded-lg bg-gray-900 p-3 text-sm leading-relaxed text-gray-100"><code x-ref="code">{{ $text }}</code></pre>
                    </div>
                @endforeach
            </div>
        </details>
    @endforeach
</div>
@endif
