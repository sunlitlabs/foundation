{{--
    On the sign-up and login pages: what the waiting link leads to. Renders nothing when
    nothing waits. The slot replaces the second sentence.
--}}
@php
    $invitations = app(\Sunlit\Foundation\Invitations\Invitations::class);
    $invitation = $invitations->enabled() ? $invitations->waiting() : null;
    $subject = $invitations->enabled() ? $invitations->waitingSubject() : null;
@endphp

@if ($invitation || $subject)
    <div {{ $attributes->merge(['class' => 'mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900']) }} role="status">
        <p class="font-medium">
            @if ($subject)
                {{ __('You have been invited to :where.', ['where' => $subject->invitationLabel()]) }}
            @elseif ($invitation->inviter)
                {{ __(':from invited you.', ['from' => $invitation->inviter->name]) }}
            @else
                {{ __('You have been invited.') }}
            @endif
        </p>
        <p class="mt-1">{{ $slot->isEmpty() ? __('You are all set as soon as you are signed in.') : $slot }}</p>
    </div>
@endif
