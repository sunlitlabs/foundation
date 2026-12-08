@props(['text' => ''])

{{-- What a person wrote, shown safely: escaped, line breaks kept, and web addresses made into links. --}}
@php
    $html = e((string) $text);
    $html = preg_replace_callback('~(https?://[^\s<]+[^\s<.,;:!?\)\]])~i', fn ($m) => '<a href="'.$m[1].'" class="underline" rel="nofollow noopener noreferrer" target="_blank">'.$m[1].'</a>', $html);
@endphp
<div {{ $attributes->class(['whitespace-pre-line break-words']) }}>{!! $html !!}</div>
