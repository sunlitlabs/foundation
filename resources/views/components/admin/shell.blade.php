@props(['title' => null])

{{--
    The Admin area's own page: a menu on the left (a drawer on phones), the same in every app.
    Every Admin screen is drawn inside it. The menu comes from Admin\AdminMenu; foundation's pages
    are in it already and an app adds its own with Admins::link(). The app's compiled styles and
    scripts are loaded from foundation.admin.assets.
--}}
@php
    $user = auth()->user();
    $menu = app(\Sunlit\Foundation\Admin\AdminMenu::class);
    $sections = $menu->sections($user);
    $waiting = $menu->attention($user);
    $roles = app(\Sunlit\Foundation\Admin\AdminRoles::class);
    $held = collect($roles->rolesFor($user))->map(fn ($key) => __($roles->get($key)?->label ?? $key))->join(', ');
    $home = config('foundation.admin.home');
    $homeUrl = $home && \Illuminate\Support\Facades\Route::has($home) ? route($home) : ($home ? url($home) : (\Illuminate\Support\Facades\Route::has('dashboard') ? route('dashboard') : url('/')));
    $assets = array_values(array_filter((array) config('foundation.admin.assets', [])));
    $built = file_exists(public_path('hot')) || file_exists(public_path('build/manifest.json'));
    $livewire = class_exists(\Livewire\Livewire::class);
    $app = config('app.name');
    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $title && $title !== __('Admin') ? $title.' · ' : '' }}{{ __('Admin') }} · {{ $app }}</title>
    <link rel="stylesheet" @if ($nonce) nonce="{{ $nonce }}" @endif href="{{ \Sunlit\Foundation\Support\Stylesheet::url('admin') }}">
    @if ($built && $assets !== [])
        @vite($assets)
    @endif
    @if ($livewire)
        @livewireStyles
    @endif
</head>
<body class="min-h-full bg-gray-50 text-gray-900 antialiased" data-admin-shell x-data="{ open: false }" x-on:keydown.escape.window="open = false">
    <a href="#admin-main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-[60] focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:text-sm focus:text-gray-900">{{ __('Skip to the page') }}</a>

    {{-- The top bar on phones and tablets. --}}
    <header class="sticky top-0 z-30 flex h-14 items-center gap-3 bg-gray-900 px-3 text-white lg:hidden">
        <button type="button" x-on:click="open = true" x-bind:aria-expanded="open.toString()" aria-controls="admin-menu"
                class="relative grid h-11 w-11 place-items-center rounded-md hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
            <span class="sr-only">{{ __('Open the Admin menu') }}</span>
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
            @if ($waiting > 0)
                <span class="absolute right-1 top-1 h-2.5 w-2.5 rounded-full bg-red-500 ring-2 ring-gray-900" aria-hidden="true"></span>
            @endif
        </button>
        <span class="min-w-0 flex-1 truncate text-sm font-semibold">{{ $title ?? __('Admin') }}</span>
        <a href="{{ $homeUrl }}" class="inline-flex min-h-11 items-center px-2 text-sm text-gray-300 hover:text-white">{{ __('Back to :app', ['app' => $app]) }}</a>
    </header>

    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-black/50 lg:hidden" x-on:click="open = false" aria-hidden="true"></div>

    <aside id="admin-menu" data-admin-menu
           class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col bg-gray-900 text-gray-300 transition-transform duration-200 max-lg:-translate-x-full lg:w-64"
           x-bind:class="{ 'max-lg:!translate-x-0': open }"
           x-bind:aria-hidden="(! open && window.innerWidth < 1024) ? 'true' : 'false'">
        <div class="flex h-14 shrink-0 items-center gap-3 px-4">
            <svg class="h-6 w-6 shrink-0 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4.5 6v5.5c0 4.4 3.1 8.2 7.5 9.5 4.4-1.3 7.5-5.1 7.5-9.5V6L12 3Z"/></svg>
            <div class="min-w-0 flex-1 leading-tight">
                <p class="text-sm font-semibold text-white">{{ __('Admin') }}</p>
                <p class="truncate text-xs text-gray-400">{{ $app }}</p>
            </div>
            <button type="button" x-on:click="open = false" class="grid h-11 w-11 place-items-center rounded-md hover:bg-white/10 lg:hidden">
                <span class="sr-only">{{ __('Close the menu') }}</span>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>

        <nav class="min-h-0 flex-1 overflow-y-auto px-3 pb-4 [scrollbar-width:thin] [scrollbar-color:#4b5563_transparent]" aria-label="{{ __('Admin') }}">
            @foreach ($sections as $section)
                <div class="mt-4 first:mt-1">
                    @if ($section['key'] !== \Sunlit\Foundation\Admin\AdminMenu::OVERVIEW)
                        <p class="px-3 pb-1 text-[0.68rem] font-semibold uppercase tracking-wider text-gray-500">{{ $section['label'] }}</p>
                    @endif
                    <ul class="space-y-0.5">
                        @foreach ($section['items'] as $item)
                            <li>
                                <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                                   @class([
                                       'flex min-h-11 items-center gap-3 rounded-md px-3 py-2 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-white',
                                       'bg-white/10 font-medium text-white' => $item['active'],
                                       'hover:bg-white/5 hover:text-white' => ! $item['active'],
                                   ])>
                                    <span class="min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
                                    @if ($item['badge'])
                                        <span class="rounded-full bg-red-600 px-1.5 py-0.5 text-[0.7rem] font-semibold leading-none text-white tabular-nums"><span class="sr-only">{{ __('Needs attention:') }} </span>{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </nav>

        <div class="shrink-0 space-y-2 border-t border-white/10 p-3">
            <a href="{{ $homeUrl }}" class="flex min-h-11 items-center gap-2 rounded-md px-3 text-sm hover:bg-white/5 hover:text-white">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12.8 5.2a1 1 0 0 1 0 1.4L9.4 10l3.4 3.4a1 1 0 0 1-1.4 1.4L7.3 10.7a1 1 0 0 1 0-1.4l4.1-4.1a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                {{ __('Back to :app', ['app' => $app]) }}
            </a>
            @if ($user)
                <div class="px-3 text-xs leading-snug">
                    <p class="truncate font-medium text-gray-200">{{ $user->name ?? $user->email }}</p>
                    @if ($held !== '')
                        <p class="truncate text-gray-500">{{ $held }}</p>
                    @endif
                </div>
                @if (\Illuminate\Support\Facades\Route::has('logout'))
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex min-h-11 w-full items-center rounded-md px-3 text-left text-sm hover:bg-white/5 hover:text-white">{{ __('Log out') }}</button>
                    </form>
                @endif
            @endif
            <x-foundation::version class="px-3 text-gray-500" />
        </div>
    </aside>

    <main id="admin-main" class="lg:pl-64" tabindex="-1">
        {{ $slot }}
    </main>

    <x-foundation::toasts />
    <x-foundation::unsaved-changes />
@once('foundation-time-script')
<x-foundation::time-script :nonce="\Illuminate\Support\Facades\Vite::cspNonce()" />
@endonce

    @if ($livewire)
        @livewireScripts
    @endif
</body>
</html>
