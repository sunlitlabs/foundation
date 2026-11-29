<x-dynamic-component :component="$layout" :title="__('SMS Terms')">
    <article class="card">
        <h1>{{ __('SMS Terms') }}</h1>
        @if ($effective)
            <p class="muted">{{ __('Effective :date', ['date' => $effective]) }}</p>
        @endif

        <h2>Program</h2>
        <p><strong>{{ $program }}</strong> text messages, from {{ $company }}, are about {{ $purpose }}.</p>

        <h2>How you opt in</h2>
        <p>You opt in by checking the text message box (unchecked by default, and never required) when you register for an account or in your account settings, and entering your mobile number. We then text you to confirm: reply <strong>YES</strong>, or tap the link in that text. If someone else adds your number, you get one text explaining who added it and why, and nothing more unless you reply YES or tap the link.</p>

        <h2>Frequency and cost</h2>
        <p>{{ $frequency }} Message and data rates may apply, according to your mobile plan.</p>

        <h2>Opting out and help</h2>
        <p>Reply <strong>STOP</strong> to any message to stop receiving texts; we will confirm and send nothing more. Reply <strong>START</strong> to sign up again. Reply <strong>HELP</strong> for help{!! $contactEmail ? ', or email <a href="mailto:'.e($contactEmail).'">'.e($contactEmail).'</a>' : '' !!}. You can also turn texts off in your account settings.</p>

        <h2>Carriers</h2>
        <p>Mobile carriers are not liable for delayed or undelivered messages.</p>

        <h2>Privacy</h2>
        <p>We do not share or sell your mobile number or text messaging consent with third parties or affiliates for marketing purposes.
            @if ($privacyUrl) See our <a href="{{ $privacyUrl }}">Privacy Policy</a>. @endif
        </p>
    </article>
</x-dynamic-component>
