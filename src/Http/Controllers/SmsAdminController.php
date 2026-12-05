<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Sunlit\Foundation\Doctor\Result;
use Sunlit\Foundation\Sms\ConsentSource;
use Sunlit\Foundation\Sms\PhoneNumber;
use Sunlit\Foundation\Sms\Sms;
use Sunlit\Foundation\Sms\SmsConsent;
use Sunlit\Foundation\Sms\SmsSelfTest;
use Sunlit\Foundation\Sms\SwitchboardSetup;

/**
 * System admin > Texting: is texting working out and in? Shows how texts are sent, whether the
 * provider has called the app, and lets an admin ask a number to agree, send it a test text and
 * see whether its TEST reply arrives. The number must really agree first: this uses the same
 * consent as everything else, with no way around it.
 */
class SmsAdminController
{
    public function index(Request $request, Sms $sms): View
    {
        $user = $request->user();
        $phone = PhoneNumber::normalize($request->query('phone')) ?? PhoneNumber::normalize($user && method_exists($user, 'routeNotificationForSms') ? $user->routeNotificationForSms() : null);
        $consent = $phone ? SmsConsent::forPhone($phone) : null;

        return view('foundation::admin.texting', [
            'layout' => SystemAdminController::layout(),
            'driver' => (string) config('foundation.sms.driver'),
            'sends' => $sms->sends(),
            'connectionUrl' => route('foundation.admin.texting.connection'),
            'callback' => SwitchboardSetup::callbackUrl(),
            'last' => SmsSelfTest::lastReceived(),
            'phone' => $phone,
            'consent' => $consent,
            'test' => $phone ? SmsSelfTest::state($phone) : null,
            'restart' => $consent?->optedOutByText() ? $sms->restartInstruction() : null,
        ]);
    }

    /** The connection check, fetched after the page loads because it calls the text service. */
    public function connection(Sms $sms): JsonResponse
    {
        $result = SwitchboardSetup::enabled() ? SwitchboardSetup::doctor() : Result::ok($sms->sends() ? 'sending through '.config('foundation.sms.driver') : 'the log driver: texts are written to the log, not sent');

        return response()->json(['status' => $result->status, 'message' => $result->message]);
    }

    /** Ask the number to agree, exactly as for anyone else (double opt-in, in the app's own words). */
    public function ask(Request $request, Sms $sms): RedirectResponse
    {
        $phone = $this->phone($request);
        $user = $request->user();

        $consent = $sms->requestConsent($phone, ConsentSource::Invited, requestedBy: $user, inviter: (string) ($user->name ?? ''));

        return $this->back($phone, match (true) {
            $consent?->isConfirmed() => __('That number has already agreed to texts.'),
            $consent?->optedOutByText() => $sms->restartInstruction(),
            $consent?->isOptedOut() => __('That number opted out, so nothing was sent.'),
            default => __('Sent. Ask the owner to reply YES or tap the link, then send the test text.'),
        });
    }

    public function send(Request $request, Sms $sms): RedirectResponse
    {
        $phone = $this->phone($request);

        if (! $sms->canText($phone)) {
            return $this->back($phone, __('That number has not agreed to texts, so nothing was sent. Ask it to agree first.'), error: true);
        }

        SmsSelfTest::begin($phone);
        $sent = $sms->send($phone, $sms->message('selftest_out'), ['listen' => SmsSelfTest::listenSpec(), 'reference' => SmsSelfTest::REFERENCE]);

        return $this->back($phone, $sent
            ? __('Sent. If it arrives, reply TEST to it to check that replies come back.')
            : __('The text service did not accept it. See the connection line above, and the app log.'), error: ! $sent);
    }

    /** What the page polls while it waits for a reply. */
    public function status(Request $request): JsonResponse
    {
        $phone = PhoneNumber::normalize($request->query('phone'));
        $consent = $phone ? SmsConsent::forPhone($phone) : null;

        return response()->json([
            'consent' => $consent?->status->value ?? 'none',
            'test' => $phone ? SmsSelfTest::state($phone) : null,
        ]);
    }

    private function phone(Request $request): string
    {
        $request->validate(['phone' => ['required', function (string $attribute, mixed $value, \Closure $fail): void {
            if (PhoneNumber::normalize(is_string($value) ? $value : null) === null) {
                $fail(__('That does not look like a mobile number. Use 10 digits, or start with + and the country code.'));
            }
        }]]);

        return (string) PhoneNumber::normalize($request->input('phone'));
    }

    private function back(string $phone, string $message, bool $error = false): RedirectResponse
    {
        return redirect()->route('foundation.admin.texting', ['phone' => $phone])->with($error ? 'texting_error' : 'status', $message);
    }
}
