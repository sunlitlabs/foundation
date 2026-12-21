@props(['endpoint' => null, 'title' => __('AI assistant access (MCP)')])

{{--
    Profile section: personal access tokens (Sanctum) for the MCP server, for Claude Code and
    scripts. Needs foundation.mcp.tokens.routes and HasApiTokens on the User model.
--}}
@php
    $user = auth()->user();
    $tokens = $user && method_exists($user, 'tokens') ? $user->tokens()->latest()->get() : collect();
    $plainToken = session('foundation.access_token');
    $endpoint ??= \Sunlit\Foundation\Mcp\McpOAuth::serverUrl() ?? \Sunlit\Foundation\Mcp\McpOAuth::rootUrl().'/mcp';
    $writeAbility = 'write';
@endphp
@if ($user && \Illuminate\Support\Facades\Route::has('foundation.access-tokens.store') && \Sunlit\Foundation\Mcp\McpOAuth::allows($user))
<x-foundation::actions-script />
<section id="access-tokens" {{ $attributes->merge(['class' => 'scroll-mt-24 space-y-6']) }}>
    <header>
        <h2 class="text-base font-semibold text-gray-900">{{ $title }}</h2>
        <p class="mt-1 text-sm text-gray-600">
            {{ __('Tokens let an AI assistant such as Claude Code use :app as you, through the MCP server at', ['app' => config('app.name')]) }}
            <code class="rounded bg-gray-100 px-1 text-xs">{{ $endpoint }}</code>.
            {{ __('Send the token as "Authorization: Bearer <token>". It can only see and do what you can.') }}
        </p>
    </header>

    @if ($plainToken)
        <div class="space-y-2 rounded-md border border-amber-300 bg-amber-50 p-3" x-data="{ copied: false }">
            <p class="text-sm text-amber-900">{{ __('Copy this token now. It will not be shown again.') }}</p>
            <div class="flex items-center gap-2">
                <input type="text" readonly value="{{ $plainToken }}" x-ref="token" aria-label="{{ __('New token') }}"
                       class="min-w-0 flex-1 min-h-11 rounded-md border-gray-300 bg-white font-mono text-sm">
                <x-foundation::button variant="secondary" x-on:click="navigator.clipboard.writeText($refs.token.value); copied = true">
                    <span x-show="! copied">{{ __('Copy') }}</span><span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                </x-foundation::button>
            </div>
        </div>
    @endif

    @if (session('status') === 'access-token-revoked')
        <p class="text-sm text-green-700">{{ __('Token revoked.') }}</p>
    @endif

    <form x-data x-unsaved method="POST" action="{{ route('foundation.access-tokens.store') }}" class="space-y-3">
        @csrf
        <div>
            <label for="token_name" class="block text-sm font-medium text-gray-700">{{ __('Token name') }}</label>
            <x-foundation::input id="token_name" name="token_name" type="text" :value="old('token_name')" required maxlength="100"
                   placeholder="{{ __('e.g. Claude on my laptop') }}" class="mt-1 block w-full" />
            @foreach ($errors->accessToken->get('token_name') as $message)
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @endforeach
        </div>
        <label class="flex min-h-11 cursor-pointer items-start gap-3 py-2">
            <input type="checkbox" name="can_write" value="1" class="h-6 w-6 shrink-0 rounded border-gray-400 text-[color:var(--foundation-accent,#111827)] accent-[color:var(--foundation-accent,#111827)] focus:ring-[color:var(--foundation-accent,#111827)]">
            <span class="pt-0.5 text-sm text-gray-700">
                {{ __('Allow changes') }}
                <span class="block text-sm text-gray-600">{{ __('Without this the token is read-only.') }}</span>
            </span>
        </label>
        @if (\Sunlit\Foundation\Mcp\McpOAuth::allowsSystem($user))
            <label class="flex min-h-11 cursor-pointer items-start gap-3 py-2">
                <input type="checkbox" name="can_system" value="1" class="h-6 w-6 shrink-0 rounded border-gray-400 text-[color:var(--foundation-accent,#111827)] accent-[color:var(--foundation-accent,#111827)] focus:ring-[color:var(--foundation-accent,#111827)]">
                <span class="pt-0.5 text-sm text-gray-700">
                    {{ __('System access') }}
                    <span class="block text-sm text-gray-600">{{ __('Also works on the system address, to run the site. Leave off for everyday use.') }}</span>
                </span>
            </label>
        @endif
        <x-foundation::button>{{ __('Create token') }}</x-foundation::button>
    </form>

    @if ($tokens->isNotEmpty())
        <ul class="divide-y divide-gray-100 border-t border-gray-100">
            @foreach ($tokens as $token)
                <li class="flex items-center justify-between gap-3 py-3 text-sm">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-gray-900">{{ $token->name }}</p>
                        <p class="text-sm text-gray-600">
                            {{ in_array($writeAbility, (array) $token->abilities, true) || in_array('*', (array) $token->abilities, true) ? __('Read and write') : __('Read only') }}
                            @if (in_array('system', (array) $token->abilities, true)) &middot; {{ __('System access') }} @endif
                            &middot; {{ $token->last_used_at ? \Sunlit\Foundation\Support\Time::sentence(__('Last used :when'), $token->last_used_at, 'relative') : __('Never used') }}
                        </p>
                    </div>
                    <form method="POST" action="{{ route('foundation.access-tokens.destroy', $token->getKey()) }}" data-foundation-confirm="{{ __('Revoke this token?') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="min-h-11 shrink-0 px-2 text-red-700 hover:text-red-900">{{ __('Revoke') }}</button>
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

<x-foundation::unsaved-changes />
