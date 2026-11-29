<x-dynamic-component :component="config('foundation.legal.layout', 'foundation::layout')" :title="__('Confirm texts')">
    <div class="card">
        @if ($done)
            <h1>{{ __('You’re signed up') }}</h1>
            <p>{{ __(':program will send texts about :purpose to this number. Reply STOP to any text to opt out, or HELP for help.', ['program' => $program, 'purpose' => $purpose]) }}</p>
        @elseif ($consent && $consent->isPending())
            <h1>{{ __('Get texts from :program?', ['program' => $program]) }}</h1>
            <p>{{ __('Confirm that the number ending in :last4 should get texts from :program about :purpose.', ['last4' => substr($consent->phone, -4), 'program' => $program, 'purpose' => $purpose]) }}</p>
            <p class="muted">{{ config('foundation.sms.frequency', 'Message frequency varies.') }} {{ __('Message and data rates may apply. Reply HELP for help or STOP to opt out at any time.') }}
                @if (\Illuminate\Support\Facades\Route::has('foundation.sms-terms'))
                    <a href="{{ route('foundation.sms-terms') }}">{{ __('SMS Terms') }}</a> ·
                    <a href="{{ route('foundation.privacy') }}">{{ __('Privacy Policy') }}</a>
                @endif
            </p>
            <form method="POST" action="{{ route('foundation.sms.confirm.store', $token) }}">
                @csrf
                <button type="submit">{{ __('Yes, send me texts') }}</button>
            </form>
            <p class="muted">{{ __('Not you, or changed your mind? Just close this page; nothing more will be sent.') }}</p>
        @elseif ($consent && $consent->isConfirmed())
            <h1>{{ __('Already confirmed') }}</h1>
            <p>{{ __('This number already gets texts from :program. Reply STOP to any text to opt out.', ['program' => $program]) }}</p>
        @else
            <h1>{{ __('This link has expired') }}</h1>
            <p>{{ __('It was already used, or a newer text replaced it. Ask for a new one from your account.') }}</p>
        @endif
    </div>
</x-dynamic-component>
