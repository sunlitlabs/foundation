@props(['ticket' => null, 'status' => null])

{{-- A ticket's status as a coloured chip: amber while the team owes an answer, blue while the person does, indigo when planned, green when done, grey when closed. --}}
@php
    $feedback = app(\Sunlit\Foundation\Feedback\Feedback::class);
    $key = $ticket?->status ?? $status;
    $state = $feedback->stateOf((string) $key);
    $colors = match ($state) {
        'open' => 'bg-amber-100 text-amber-800',
        'pending' => 'bg-sky-100 text-sky-800',
        'tracked' => 'bg-indigo-100 text-indigo-800',
        'resolved' => 'bg-green-100 text-green-800',
        default => 'bg-gray-100 text-gray-600',
    };
@endphp
<span {{ $attributes->class(['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', $colors]) }}>{{ $feedback->statusLabel((string) $key) }}</span>
