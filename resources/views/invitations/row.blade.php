{{--
    One invitation in a list of the one invite flow. $sealed is what the list is for (see
    InviteSomeoneController::seal()); $inList the subject everything here is in, not repeated.
--}}
@php
    $service = app(\Sunlit\Foundation\Invitations\Invitations::class);
    $status = $invitation->status();
    $new = (int) session('foundation_invitation') === $invitation->getKey();
    $place = $invitation->subject instanceof \Sunlit\Foundation\Invitations\Contracts\AcceptsInvitations ? $invitation->subject->invitationLabel() : null;
    $mine = $invitation->inviter_id === (string) auth()->id();
    $called = $service->rules()->inviteeName($invitation);
    $contact = $invitation->email ?? $invitation->phone;
    $details = array_filter([
        $contact === $called ? null : $contact,
        implode(', ', $invitation->data['chosen'] ?? []),
        $invitation->isClaim() ? __('Password link for an added account') : null,
        ($inList ?? null) ? null : $place,
        ! $mine && $invitation->inviter ? __('From :name', ['name' => $invitation->inviter->name]) : null,
    ]);
    $action = 'inline-flex min-h-11 items-center text-sm font-medium';
@endphp
<li class="space-y-1 px-4 py-4 sm:px-6">
    <p class="flex flex-wrap items-center gap-2 font-medium text-gray-900">
        <span class="min-w-0 break-words">{{ $called }}</span>
        @if ($status !== 'pending')
            <x-foundation::badge tone="neutral">{{ $status === 'revoked' ? __('Cancelled') : __(ucfirst($status)) }}</x-foundation::badge>
        @elseif ($invitation->text_pending_at)
            <x-foundation::badge tone="warning">{{ __('Waiting for YES') }}</x-foundation::badge>
        @elseif (isset($invitation->data['guest_at']))
            <x-foundation::badge tone="neutral">{{ __('Joined without an account') }}</x-foundation::badge>
        @else
            <x-foundation::badge tone="warning">{{ __('Pending') }}</x-foundation::badge>
        @endif
    </p>
    <p class="break-words text-sm text-gray-500">
        @foreach ($details as $detail)
            {{ $detail }} &middot;
        @endforeach
        <x-foundation::time :value="$invitation->created_at" format="date" />
        @if ($status === 'pending' && $invitation->expires_at)
            &middot; {{ \Sunlit\Foundation\Support\Time::sentence(__('expires :date'), $invitation->expires_at, 'date') }}
        @endif
    </p>
    @if ($status === 'pending')
        <details @if ($new) open @endif>
            <summary class="{{ $action }} cursor-pointer text-gray-600 hover:text-gray-900">{{ __('Share link or show QR code') }}</summary>
            <x-foundation::share-link class="mb-2 mt-1" :url="$invitation->url()" :text="$service->words($invitation)" :email="$invitation->email" :phone="$invitation->phone" :qr="$new && session('foundation_invitation_qr')" />
        </details>
        <div class="flex flex-wrap items-center gap-x-5">
            @if ($invitation->email || ($invitation->phone && $service->canSendTexts()))
                <form method="POST" action="{{ route('foundation.invitations.resend', $invitation->getKey()) }}">
                    @csrf
                    <input type="hidden" name="subject" value="{{ $sealed }}">
                    <button type="submit" class="{{ $action }} text-gray-600 hover:text-gray-900">{{ __('Send again') }}</button>
                </form>
            @endif
            <form method="POST" action="{{ route('foundation.invitations.cancel', $invitation->getKey()) }}" data-foundation-confirm="{{ __('Cancel this invitation? Its link stops working.') }}">
                @csrf
                <input type="hidden" name="subject" value="{{ $sealed }}">
                <button type="submit" class="{{ $action }} text-red-600 hover:text-red-800">{{ __('Cancel invitation') }}</button>
            </form>
        </div>
    @endif
</li>
