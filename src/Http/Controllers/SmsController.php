<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Sunlit\Foundation\Sms\Contracts\HandlesInboundEvents;
use Sunlit\Foundation\Sms\Sms;
use Sunlit\Foundation\Sms\SmsConsent;
use Sunlit\Foundation\Sms\SmsSelfTest;
use Symfony\Component\HttpFoundation\Response;

/**
 * The SMS provider's inbound webhook, and the confirm-by-link page from the opt-in text.
 */
class SmsController
{
    public function inbound(Request $request, Sms $sms): Response
    {
        $provider = $sms->provider();
        abort_unless($provider->verifyInbound($request), 403);

        if ($provider instanceof HandlesInboundEvents && ($event = $provider->handleEvent($request, $sms))) {
            SmsSelfTest::received('event');

            return $event;
        }

        SmsSelfTest::received('text');

        $message = $provider->parseInbound($request);

        return $provider->inboundResponse($message ? $sms->handleInbound($message) : null);
    }

    /**
     * Shows a button rather than confirming on GET, so link previews and scanners can't
     * agree on the person's behalf.
     */
    public function show(string $token, Sms $sms): View
    {
        $consent = SmsConsent::query()->where('token', $token)->first();

        return view('foundation::sms.confirm', [
            'consent' => $consent,
            'token' => $token,
            'program' => $sms->program(),
            'purpose' => $sms->purpose(),
            'done' => false,
        ]);
    }

    public function confirm(string $token, Sms $sms): View
    {
        $consent = SmsConsent::query()->where('token', $token)->first();
        abort_unless($consent && $consent->isPending(), 404);

        $sms->confirm($consent, 'link');

        return view('foundation::sms.confirm', [
            'consent' => $consent,
            'token' => $token,
            'program' => $sms->program(),
            'purpose' => $sms->purpose(),
            'done' => true,
        ]);
    }
}
