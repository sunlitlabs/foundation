{{-- The consent wording for an SMS opt-in checkbox. Put it right beside the (unchecked, optional) checkbox. --}}
@php($legal = app(\Sunlit\Foundation\Legal\Legal::class))
<span {{ $attributes }}>
    {{ app(\Sunlit\Foundation\Sms\Sms::class)->disclosure() }}
    @if ($legal->privacyUrl() || $legal->smsTermsUrl())
        {{ __('See our') }}
        @if ($legal->privacyUrl())<a href="{{ $legal->privacyUrl() }}" target="_blank" rel="noopener" class="underline">{{ __('Privacy Policy') }}</a>@endif
        @if ($legal->privacyUrl() && $legal->smsTermsUrl()) {{ __('and') }} @endif
        @if ($legal->smsTermsUrl())<a href="{{ $legal->smsTermsUrl() }}" target="_blank" rel="noopener" class="underline">{{ __('SMS Terms') }}</a>@endif.
    @endif
</span>
