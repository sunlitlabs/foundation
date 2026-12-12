{{--
    A menu link to "Invite someone", shown only to people who may. Pass the app's link classes,
    and an icon or other words in the slot.
--}}
@if (\Illuminate\Support\Facades\Route::has('foundation.invitations') && app(\Sunlit\Foundation\Invitations\Invitations::class)->mayInvite(auth()->user()))
    <a href="{{ route('foundation.invitations') }}" {{ $attributes }}>{{ $slot->isEmpty() ? __('Invite someone') : $slot }}</a>
@endif
