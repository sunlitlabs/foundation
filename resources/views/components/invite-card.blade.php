@props([
    'url',
    'code',
    'enabled' => true,
    'title' => __('Invite people'),
    'shareTitle' => config('app.name'),
    'shareText' => null,
])

{{--
    Inviting people to a tenant: a QR code of the join link (people point a phone camera at it),
    the code to read out, and a share button (the share sheet, or copy the link). Put the app's own
    explanation in the default slot and its buttons (new code, turn invites off) in the actions slot.
    Root attributes merge, so pass the app's card class: <x-foundation::invite-card class="card p-4" ...>.
--}}
<section {{ $attributes->merge(['class' => 'space-y-4']) }} x-data="{ copied: false }">
    @isset($heading)
        {{ $heading }}
    @else
        <h2 class="font-semibold text-gray-900">{{ $title }}</h2>
    @endisset

    <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
        @if ($enabled)
            <div class="mx-auto w-48 shrink-0 rounded-xl border border-gray-200 bg-white p-2 sm:mx-0 [&_svg]:h-auto [&_svg]:w-full" role="img" aria-label="{{ __('QR code that opens the invite link') }}">
                {!! \Sunlit\Foundation\Support\QrCode::svg($url) !!}
            </div>
        @endif

        <div class="min-w-0 space-y-3">
            <div class="text-sm text-gray-600">
                @if (trim($slot) !== '')
                    {{ $slot }}
                @elseif ($enabled)
                    {{ __('Anyone with this link, code or QR code can join. Without an account, they sign up first and land here.') }}
                @else
                    {{ __('Invites are turned off, so the code and link do not work right now.') }}
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <p @class(['font-mono text-2xl font-semibold tracking-widest', 'text-gray-900' => $enabled, 'text-gray-400 line-through' => ! $enabled])>{{ $code }}</p>
                @if ($enabled)
                    <button type="button"
                            class="inline-flex min-h-11 items-center gap-2 rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2"
                            x-on:click="navigator.share ? navigator.share({ title: {{ \Illuminate\Support\Js::from($shareTitle) }}, text: {{ \Illuminate\Support\Js::from($shareText ?? __('Join me on :app', ['app' => config('app.name')])) }}, url: {{ \Illuminate\Support\Js::from($url) }} }).catch(() => {}) : (navigator.clipboard?.writeText({{ \Illuminate\Support\Js::from($url) }}), copied = true, setTimeout(() => copied = false, 2000))">
                        <span x-show="! copied">{{ __('Share link') }}</span><span x-show="copied" x-cloak>{{ __('Link copied') }}</span>
                    </button>
                @endif
            </div>

            @if ($enabled)
                <p class="break-all font-mono text-xs text-gray-500">{{ $url }}</p>
            @endif

            @isset($actions)
                <div class="flex flex-wrap gap-2">{{ $actions }}</div>
            @endisset
        </div>
    </div>
</section>
