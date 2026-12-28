{{--
    A generic privacy policy for a small self-hosted app. It is a starting point, not legal advice:
    publish the views (vendor:publish --tag=foundation-views) and adjust it to what your app does.
--}}
<x-dynamic-component :component="$layout" :title="__('Privacy Policy')">
    <article class="card">
        <h1>{{ __('Privacy Policy') }}</h1>
        @if ($effective)
            <p class="muted">{{ __('Effective :date', ['date' => $effective]) }}</p>
        @endif

        <p>This policy explains what information {{ $company }} ("we", "us") collects when you use {{ $app }} at <a href="{{ $appUrl }}">{{ $appUrl }}</a>, how we use it, and the choices you have. We collect only what we need to run the service, and we do not sell your personal information.</p>

        <h2>Information we collect</h2>
        <ul>
            <li><strong>Account details</strong> you give us when you register or are invited: your name, email address and password (stored only as a secure hash).</li>
            <li><strong>Mobile phone number</strong>, if you choose to give it, along with a record of your text message consent (when and how you agreed or opted out).</li>
            <li><strong>Content you add</strong>, such as notes, records, schedules, files and anything else you enter into {{ $app }}. People in a shared space you belong to can see what is shared there.</li>
            <li><strong>Technical information</strong> our servers log automatically, such as IP address, browser type and the pages requested, used for security and troubleshooting.</li>
            <li><strong>Cookies</strong> needed to keep you signed in and protect forms. We do not use advertising or third-party tracking cookies.</li>
        </ul>

        <h2>How we use information</h2>
        <ul>
            <li>To provide, maintain and secure the service, and to sign you in.</li>
            <li>To send messages you asked for or that relate to your account, such as reminders, notices and invitations, by email or, if you opted in, by text message.</li>
            <li>To respond to your requests and support questions.</li>
            <li>To meet legal obligations and prevent abuse.</li>
        </ul>

        <h2>Text messages (SMS)</h2>
        <p>If you opt in, {{ $program }} sends text messages about {{ $purpose }} to the number you provide. You opt in by checking an unchecked box when you register or in your account settings, and then confirming by replying YES to our first text or tapping the link in it. If someone else adds your number, we send one text asking whether you agree, and nothing more unless you do. {{ $frequency }} Message and data rates may apply. Reply <strong>STOP</strong> to any text to opt out, or <strong>HELP</strong> for help. You can also turn texts off in your account.</p>
        <p><strong>We do not sell or share your SMS opt-in data or personal information with third parties for marketing purposes.</strong> We do not share, sell or rent your mobile phone number or text messaging consent with third parties or affiliates for their marketing or promotional purposes. Text messaging originator opt-in data and consent are never shared with any third parties, except the messaging provider that delivers our texts on our behalf.</p>
        @if ($smsTermsUrl)
            <p>See our <a href="{{ $smsTermsUrl }}">SMS Terms</a> for details.</p>
        @endif

        @if ($aiProvider)
            <h2>Artificial intelligence</h2>
            <p>Some features of {{ $app }} use an AI service from {{ $aiProvider }}. When you use one, what you give it, such as text, photos and documents, is sent to {{ $aiProvider }} to produce the result, and is handled under that company's terms. We keep a count of AI requests and their estimated cost, not a copy of what was sent or answered. Results can be wrong, so check them.</p>
        @endif

        <h2>How we share information</h2>
        <p>We share personal information only:</p>
        <ul>
            <li>With service providers that help us run {{ $app }}, such as hosting, email delivery and text message delivery, who may use it only to provide those services to us.</li>
            <li>With other members of a shared space you join, limited to what is shared in that space.</li>
            <li>When required by law, or to protect the rights, safety and property of our users or others.</li>
            <li>With your consent, or as part of a merger or transfer of the service, in which case this policy continues to apply.</li>
        </ul>

        <h2>Retention</h2>
        <p>We keep your information while your account is active and as needed to provide the service. When you delete your account, we delete or anonymise your personal information within a reasonable time, except where we must keep it for legal reasons. Records of text message consent and opt-outs may be kept as long as needed to show we honoured them.</p>

        <h2>Security</h2>
        <p>We use reasonable safeguards such as encrypted connections and hashed passwords. No method of transmission or storage is completely secure, so we cannot guarantee absolute security.</p>

        <h2>Your choices and rights</h2>
        <p>You can view and update your account information at any time, turn email or text messages off, and delete your account. Depending on where you live, you may have rights to access, correct, delete or export your personal information, or to object to certain uses. Contact us to make a request; we will not discriminate against you for exercising your rights.</p>

        <h2>Children</h2>
        <p>{{ $app }} is not directed to children under 13, and we do not knowingly collect personal information from them. A parent or guardian who believes a child has given us information can contact us and we will delete it.</p>

        <h2>Changes to this policy</h2>
        <p>We may update this policy from time to time. We will post the new version here with a new effective date, and tell you about significant changes.</p>

        <h2>Contact</h2>
        <p>Questions about this policy or your information:
            @if ($contactEmail) <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>@else {{ $company }} @endif
            @if ($mailingAddress)<br>{{ $mailingAddress }}@endif
        </p>
        @if ($jurisdiction)
            <p class="muted">This policy is governed by the laws of {{ $jurisdiction }}.</p>
        @endif
    </article>
</x-dynamic-component>
