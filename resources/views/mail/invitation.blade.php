<x-mail::message>
@foreach ($lines as $line)
{{ $line }}

@endforeach
<x-mail::button :url="$url">
{{ $action }}
</x-mail::button>
@foreach ($after as $line)

{{ $line }}
@endforeach
</x-mail::message>
