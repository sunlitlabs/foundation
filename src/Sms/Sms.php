<?php

namespace Sunlit\Foundation\Sms;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Sunlit\Foundation\Sms\Contracts\SmsProvider;
use Sunlit\Foundation\Sms\Contracts\TracksConsent;
use Sunlit\Foundation\Sms\Events\SmsConsentChanged;

/**
 * The app's text messaging, with consent built in: nothing is sent to a number until its owner
 * has confirmed (double opt-in), STOP always wins, and every step is logged on the SmsConsent.
 *
 *     $sms->requestConsent($phone, ConsentSource::Registration, owner: $user);  // texts "Reply YES..."
 *     $sms->requestConsent($phone, ConsentSource::Invited, owner: $staff, inviter: 'Ann');
 *     $sms->send($phone, 'Your pickup is tomorrow.');  // false unless confirmed
 */
class Sms
{
    /** @var list<callable(InboundMessage, SmsConsent): ?string> */
    private array $replyHandlers = [];

    private bool $claimed = false;

    public function __construct(private SmsManager $manager) {}

    /**
     * Let the app answer texts from confirmed numbers (YES/NO to a question it asked, say).
     * The handler gets (InboundMessage $message, SmsConsent $consent) and returns the reply text,
     * '' to claim the text without replying, or null to pass. Handlers run in the order added and
     * the first non-null answer wins. STOP and HELP are always handled first, START/UNSTOP never
     * reach handlers, and texts from unknown, pending or opted-out numbers never do either.
     *
     * @param  callable(InboundMessage, SmsConsent): ?string  $handler
     */
    public function onReply(callable $handler): void
    {
        $this->replyHandlers[] = $handler;
    }

    /** Whether the app answers replies itself (a provider that routes replies, like Switchboard, then listens for them). */
    public function hasReplyHandlers(): bool
    {
        return $this->replyHandlers !== [];
    }

    /**
     * Whether the last inbound text was something the app dealt with (STOP, HELP, a YES that
     * confirmed someone, or a reply handler's answer) rather than something nobody here wanted.
     * A provider that shares a number between apps hands unclaimed texts to someone else.
     */
    public function wasClaimed(): bool
    {
        return $this->claimed;
    }

    public function provider(): SmsProvider
    {
        return $this->manager->provider();
    }

    /** Whether texts actually leave the app (anything but the log driver). */
    public function sends(): bool
    {
        return $this->manager->getDefaultDriver() !== 'log';
    }

    /**
     * The name that opens every text. With foundation.sms.brand set (the company the A2P campaign is
     * registered to) it reads "Haven by Sunlit Labs", so opt-in pages and texts match the registered
     * brand, which carriers compare.
     */
    public function program(): string
    {
        $program = (string) (config('foundation.sms.program') ?: app(\Sunlit\Foundation\Registration\Registration::class)->name() ?: 'This app');
        $brand = (string) config('foundation.sms.brand');

        return $brand !== '' && ! str_contains(strtolower($program), strtolower($brand)) ? $program.' by '.$brand : $program;
    }

    public function purpose(): string
    {
        return (string) config('foundation.sms.purpose', 'account notices, reminders and sign-in verification codes');
    }

    /**
     * The words shown beside the opt-in checkbox, saved with each consent as what was agreed to.
     */
    public function disclosure(): string
    {
        // A provider that keeps its own record (Switchboard) is also told the person's name.
        return $this->provider() instanceof TracksConsent
            ? $this->message('disclosure').' '.$this->message('disclosure_shared')
            : $this->message('disclosure');
    }

    public function canText(?string $phone): bool
    {
        return (bool) SmsConsent::forPhone($phone)?->isConfirmed();
    }

    /**
     * Send a text to a number that has confirmed. Returns false (and sends nothing) otherwise.
     *
     * @param  array<string, mixed>  $options  provider options, e.g. ['gateway' => 'vtext.com']
     */
    public function send(?string $phone, string $body, array $options = []): bool
    {
        $to = PhoneNumber::normalize($phone);
        if (! $to || ! $this->canText($to)) {
            Log::info('SMS: not sent, this number has not agreed to texts.', ['to' => $to ? PhoneNumber::mask($to) : null]);

            return false;
        }

        return $this->provider()->send($to, $body, $options);
    }

    /**
     * Ask a number to confirm it wants texts. Self sign-ups (registration, profile) record the
     * disclosure, IP and browser as evidence; Invited means someone else added the number, so the
     * text says who and nothing follows unless the person agrees. A confirmed number is left
     * alone, and a number that opted out is never re-asked on someone else's behalf.
     *
     * @param  array<string, mixed>  $options  provider options for the confirmation text
     */
    public function requestConsent(
        ?string $phone,
        ConsentSource $source,
        ?Model $owner = null,
        ?Model $requestedBy = null,
        ?string $inviter = null,
        array $options = [],
        ?Request $request = null,
    ): ?SmsConsent {
        $phone = PhoneNumber::normalize($phone);
        if (! $phone) {
            return null;
        }

        $consent = SmsConsent::query()->firstOrNew(['phone' => $phone]);

        if ($owner && ! $consent->owner_type) {
            $consent->owner()->associate($owner);
        }

        if ($consent->exists && $consent->isConfirmed()) {
            $consent->save();

            return $consent;
        }

        if ($consent->exists && $consent->isOptedOut() && $source === ConsentSource::Invited) {
            $consent->record('invite skipped: opted out')->save();

            return $consent;
        }

        // Someone who texted STOP is blocked at the carrier: a new request would never arrive, and only
        // START to the number brings them back (see optedOutByText() and restartInstruction()).
        if ($consent->exists && $consent->optedOutByText()) {
            $consent->record('request skipped: opted out by STOP')->save();

            return $consent;
        }

        $resendAfter = (int) config('foundation.sms.resend_after_seconds', 60);
        if ($consent->exists && $consent->isPending() && $consent->requested_at?->gt(now()->subSeconds($resendAfter))) {
            return $consent;
        }

        $invited = $source === ConsentSource::Invited;
        $request ??= app()->bound('request') ? app('request') : null;

        $consent->fill([
            'status' => ConsentStatus::Pending,
            'source' => $source,
            'requested_by_id' => $requestedBy?->getKey(),
            'token' => Str::random(40),
            'requested_at' => now(),
            'ip' => $invited ? null : $request?->ip(),
            'user_agent' => $invited ? null : Str::limit((string) $request?->userAgent(), 250, ''),
        ]);

        $text = $this->message($invited ? 'invite' : 'request', [
            'inviter' => $inviter ?: __('Someone'),
            'confirm' => $this->confirmInstruction($consent),
        ]);

        if ($this->termsInRequest()) {
            $text .= ' '.$this->message('terms_line', ['terms' => route('foundation.sms-terms')]);
        }
        $consent->consent_text = $invited ? $text : $this->disclosure();
        $consent->record('requested', $source->value)->save();

        $this->provider()->send($phone, $text, $options + ['kind' => 'consent_request', 'evidence' => $this->consentEvidence($consent)]);

        // The provider may already have settled it (Switchboard says the number opted out).
        $consent = $consent->fresh() ?? $consent;
        SmsConsentChanged::dispatch($consent);

        return $consent;
    }

    /**
     * Whether the opt-in text links the app's SMS terms (foundation.sms.terms_in_request: true or false;
     * by default only when texts go through a provider that keeps its own record, like Switchboard,
     * where the person otherwise has nothing but the number to go on).
     */
    private function termsInRequest(): bool
    {
        $setting = config('foundation.sms.terms_in_request');

        return Route::has('foundation.sms-terms') && ($setting ?? $this->provider() instanceof TracksConsent);
    }

    /**
     * What a provider that keeps its own record needs to know about how this person was asked: the
     * words agreed to, the app's own confirmation, terms and privacy pages, and the browser.
     *
     * @return array<string, mixed>
     */
    private function consentEvidence(SmsConsent $consent): array
    {
        return [
            'source' => $consent->source?->value,
            'program' => $this->program(),
            'purpose' => $this->purpose(),
            'text' => $consent->consent_text,
            'confirm_url' => $this->confirmUrl($consent),
            'terms_url' => Route::has('foundation.sms-terms') ? route('foundation.sms-terms') : null,
            'privacy_url' => Route::has('foundation.privacy') ? route('foundation.privacy') : null,
            'requested_at' => \Sunlit\Foundation\Support\Utc::iso($consent->requested_at),
            'ip' => $consent->ip,
            'user_agent' => $consent->user_agent,
        ];
    }

    /**
     * Mark a number as agreeing to texts. $via is how: "sms" (replied YES), "link", or "web".
     *
     * @param  array<string, mixed>  $options
     */
    public function confirm(SmsConsent|string $consent, string $via, bool $sendWelcome = true, array $options = []): ?SmsConsent
    {
        $consent = $consent instanceof SmsConsent ? $consent : SmsConsent::forPhone($consent);
        if (! $consent || $consent->isConfirmed()) {
            return $consent;
        }

        $consent->fill([
            'status' => ConsentStatus::Confirmed,
            'confirmed_at' => now(),
            'confirmed_via' => $via,
            'token' => null,
        ])->record('confirmed', $via)->save();

        // Someone who replied YES reached the provider first; only the app's own pages need telling.
        if ($this->provider() instanceof TracksConsent && $via !== 'sms') {
            $this->provider()->consentConfirmed($consent, $via);
        }

        if ($sendWelcome) {
            $this->provider()->send($consent->phone, $this->message('welcome'), $options);
        }

        SmsConsentChanged::dispatch($consent);

        return $consent;
    }

    /**
     * Stop all texts to a number (STOP, or turned off in the app). Creates the record if the
     * number was unknown, so later invites to it are skipped.
     */
    public function optOut(SmsConsent|string $consent, string $via): ?SmsConsent
    {
        if (! $consent instanceof SmsConsent) {
            $phone = PhoneNumber::normalize($consent);
            if (! $phone) {
                return null;
            }
            $consent = SmsConsent::query()->firstOrNew(['phone' => $phone], ['source' => ConsentSource::Keyword]);
        }

        if ($consent->exists && $consent->isOptedOut()) {
            return $consent;
        }

        $consent->fill([
            'status' => ConsentStatus::OptedOut,
            'opted_out_at' => now(),
            'token' => null,
        ])->record('opted out', $via)->save();

        // Turned off in the app (not STOP, which Switchboard already knows): it forgets the agreement
        // too, so turning texts back on asks again instead of silently counting the old yes.
        if ($this->provider() instanceof TracksConsent && $via !== 'sms') {
            $this->provider()->consentRevoked($consent, $via);
        }

        SmsConsentChanged::dispatch($consent);

        return $consent;
    }

    /**
     * Act on a text someone sent in (YES, STOP, HELP...) and return the reply to send back,
     * or null for none.
     */
    public function handleInbound(InboundMessage $message): ?string
    {
        $keyword = $message->keyword();
        $keywords = (array) config('foundation.sms.keywords', []);
        $providerAnswers = $this->provider()->answersStandardKeywords();
        $standard = ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'START', 'UNSTOP', 'HELP', 'INFO'];
        $reply = fn (string $key) => $providerAnswers && in_array($keyword, $standard, true) ? null : $this->message($key);
        $this->claimed = false;

        if (in_array($keyword, (array) ($keywords['stop'] ?? []), true)) {
            $this->optOut($message->from, 'sms');
            $this->claimed = true;

            return $reply('stopped');
        }

        if (in_array($keyword, (array) ($keywords['help'] ?? []), true)) {
            $this->claimed = true;

            return $reply('help');
        }

        // System > Texting: a TEST reply from a number an admin is testing.
        if ($keyword === SmsSelfTest::KEYWORD) {
            $consent = SmsConsent::forPhone($message->from);
            $answer = $consent?->isConfirmed() ? SmsSelfTest::claims($message, $consent) : null;

            if ($answer !== null) {
                $this->claimed = true;

                return $answer;
            }
        }

        if ($this->replyHandlers !== [] && ! in_array($keyword, ['START', 'UNSTOP'], true)) {
            $consent = SmsConsent::forPhone($message->from);

            if ($consent?->isConfirmed()) {
                foreach ($this->replyHandlers as $handler) {
                    $answer = $handler($message, $consent);
                    if ($answer !== null) {
                        $this->claimed = true;

                        return $answer === '' ? null : $answer;
                    }
                }
            }
        }

        if (in_array($keyword, (array) ($keywords['confirm'] ?? []), true)) {
            $consent = SmsConsent::forPhone($message->from);

            // A YES from someone who already agreed answers nothing here, so it stays unclaimed.
            if ($consent?->isConfirmed()) {
                return $reply('already');
            }

            $this->claimed = true;

            // YES answers a request we sent. START from an unknown or opted-out number is the
            // person signing up by texting us themselves.
            if (! $consent || $consent->isOptedOut()) {
                if (! in_array($keyword, ['START', 'UNSTOP', 'JOIN'], true)) {
                    return $reply('help');
                }
                $consent ??= new SmsConsent(['phone' => $message->from, 'source' => ConsentSource::Keyword]);
            }

            $this->confirm($consent, 'sms', sendWelcome: false);

            return $reply('welcome');
        }

        return null;
    }

    /** What to tell someone who texted STOP and now wants texts again (only START to the number does it). */
    public function restartInstruction(): string
    {
        return $this->message('restart');
    }

    public function confirmUrl(SmsConsent $consent): ?string
    {
        return $consent->token && Route::has('foundation.sms.confirm')
            ? route('foundation.sms.confirm', $consent->token)
            : null;
    }

    private function confirmInstruction(SmsConsent $consent): string
    {
        $link = $this->confirmUrl($consent);
        $replies = $this->provider()->receivesReplies();

        return match (true) {
            $replies && $link !== null => $this->message('confirm_reply_or_link', ['link' => $link]),
            $replies => $this->message('confirm_reply'),
            default => $this->message('confirm_link', ['link' => (string) $link]),
        };
    }

    /**
     * A configured message with :program, :purpose, :contact and any extra placeholders filled.
     *
     * @param  array<string, string>  $replace
     */
    public function message(string $key, array $replace = []): string
    {
        $text = (string) config("foundation.sms.messages.{$key}", '');
        $contact = (string) (config('foundation.sms.contact') ?: config('foundation.legal.contact_email') ?: config('app.url'));

        $replace += ['program' => $this->program(), 'purpose' => $this->purpose(), 'contact' => $contact];
        uksort($replace, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($replace as $name => $value) {
            $text = str_replace(':'.$name, $value, $text);
        }

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
