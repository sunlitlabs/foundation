@props(['title' => null])
@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    <style @if ($nonce) nonce="{{ $nonce }}" @endif>
        :root { --bg: #fafaf9; --card: #fff; --text: #1c1917; --muted: #57534e; --line: #e7e5e4; --accent: #3f6212; }
        @media (prefers-color-scheme: dark) { :root { --bg: #1c1917; --card: #292524; --text: #f5f5f4; --muted: #a8a29e; --line: #44403c; --accent: #a3e635; } }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.6 ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { max-width: 46rem; margin: 0 auto; padding: 2rem 1rem 4rem; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 1.5rem; }
        h1 { font-size: 1.75rem; line-height: 1.2; margin: 0 0 .25rem; }
        h2 { font-size: 1.15rem; margin: 2rem 0 .5rem; }
        p, li { color: var(--text); }
        .muted { color: var(--muted); font-size: .9rem; }
        a { color: var(--accent); }
        button { font: inherit; background: var(--accent); color: var(--card); border: 0; border-radius: 8px; padding: .75rem 1.25rem; min-height: 44px; cursor: pointer; }
        header { margin-bottom: 1.5rem; }
        header a { color: var(--muted); text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
<main>
    <header><a href="{{ url('/') }}">{{ config('app.name') }}</a></header>
    {{ $slot }}
</main>
@once('foundation-time-script')
<x-foundation::time-script :nonce="\Illuminate\Support\Facades\Vite::cspNonce()" />
@endonce
</body>
</html>
