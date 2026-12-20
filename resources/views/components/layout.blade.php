@props(['title' => null])
@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    <link rel="stylesheet" @if ($nonce) nonce="{{ $nonce }}" @endif href="{{ \Sunlit\Foundation\Support\Stylesheet::url('page') }}">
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
