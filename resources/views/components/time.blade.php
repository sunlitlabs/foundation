{{--
    A stored UTC moment as the viewer reads it:

        <x-foundation::time :value="$post->created_at" format="relative" />

    format: date, time, datetime (default) or relative ("5 minutes ago", kept current).
    zone: show this zone instead of the viewer's. Extra attributes go on the <time> element.
    A null value renders the slot (nothing when empty).
    Needs <x-foundation::time-script /> once at the end of each layout's <body>.
--}}@props(['value' => null, 'format' => 'datetime', 'zone' => null])
@if($value === null || $value === ''){{ $slot }}@else{{ \Sunlit\Foundation\Support\Time::html($value, $format, $zone, (string) $attributes) }}@endif
