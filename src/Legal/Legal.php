<?php

namespace Sunlit\Foundation\Legal;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Sunlit\Foundation\Sms\Sms;

/**
 * Values for the privacy policy and SMS terms pages, from config('foundation.legal').
 */
class Legal
{
    public function __construct(private Sms $sms) {}

    public function company(): string
    {
        return (string) (config('foundation.legal.company') ?: config('app.name'));
    }

    public function privacyUrl(): ?string
    {
        return Route::has('foundation.privacy') ? route('foundation.privacy') : null;
    }

    public function smsTermsUrl(): ?string
    {
        return Route::has('foundation.sms-terms') ? route('foundation.sms-terms') : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(): array
    {
        $effective = config('foundation.legal.effective');

        return [
            'company' => $this->company(),
            'app' => (string) config('app.name'),
            'appUrl' => rtrim((string) config('app.url'), '/'),
            'contactEmail' => config('foundation.legal.contact_email'),
            'mailingAddress' => config('foundation.legal.mailing_address'),
            // Named only while AI is set up: until then nothing goes to a provider.
            'aiProvider' => app(\Sunlit\Foundation\Ai\Ai::class)->providerLabel(),
            'effective' => $effective ? Carbon::parse($effective)->format('F j, Y') : null,
            'jurisdiction' => config('foundation.legal.jurisdiction'),
            'program' => $this->sms->program(),
            'purpose' => $this->sms->purpose(),
            'frequency' => (string) config('foundation.sms.frequency', 'Message frequency varies.'),
            'privacyUrl' => $this->privacyUrl(),
            'smsTermsUrl' => $this->smsTermsUrl(),
            'layout' => (string) config('foundation.legal.layout', 'foundation::layout'),
        ];
    }
}
