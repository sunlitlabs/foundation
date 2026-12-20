<?php

namespace Sunlit\Foundation\Sms\Providers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Sunlit\Foundation\Sms\Contracts\HandlesInboundEvents;
use Sunlit\Foundation\Sms\Contracts\SmsProvider;
use Sunlit\Foundation\Sms\Contracts\TracksConsent;
use Sunlit\Foundation\Sms\InboundMessage;
use Sunlit\Foundation\Sms\Sms;
use Sunlit\Foundation\Sms\SmsConsent;
use Sunlit\Foundation\Sms\SmsSelfTest;
use Sunlit\Foundation\Sms\SwitchboardClient;
use Symfony\Component\HttpFoundation\Response;

/**
 * Texts through Switchboard, the homelab's shared messaging service, instead of a messaging
 * service of the app's own. Switchboard owns the number; the app still owns its people, so the
 * opt-in box, the confirmation page, the terms and the privacy policy stay the app's own, and
 * the person never sees Switchboard.
 *
 *  - Out: every text is a call to Switchboard's client API. The opt-in request goes as a consent
 *    request carrying the app's own wording and evidence; everything else is an ordinary message
 *    (Switchboard refuses numbers that have not agreed).
 *  - In: Switchboard posts replies the app is listening for, and consent changes (someone replied
 *    YES or STOP to the number), to POST /sms/inbound, signed with the app's callback secret.
 *    A reply the app's handlers produce is sent back as a message.
 *  - STOP, START and HELP are Switchboard's: the app only hears that someone opted out.
 */
class SwitchboardProvider implements HandlesInboundEvents, SmsProvider, TracksConsent
{
    private ?string $replyTo = null;

    private ?int $listenerId = null;

    private ?string $reference = null;

    /** @param array<string, mixed> $config */
    public function __construct(private SwitchboardClient $client, private array $config = []) {}

    public function client(): SwitchboardClient
    {
        return $this->client;
    }

    public function send(string $to, string $body, array $options = []): bool
    {
        if (($options['kind'] ?? null) === 'consent_request') {
            $status = $this->client->requestConsent($to, $body, (array) ($options['evidence'] ?? []));

            // Switchboard keeps consent per app and STOP per number. "opted_out": the number said STOP
            // while the app was not looking. "agreed": this app already has them, and a webhook was
            // lost. Either way the app's own record catches up at once.
            match ($status) {
                'opted_out' => app(Sms::class)->optOut($to, 'sms'),
                'agreed' => app(Sms::class)->confirm($to, 'sms', sendWelcome: false),
                default => null,
            };

            return $status !== null;
        }

        return $this->client->sendMessage($to, $body, [
            'reference' => $options['reference'] ?? null,
            'channel_options' => $options['channel_options'] ?? null,
            'listen' => $this->listen($options['listen'] ?? null),
        ]);
    }

    public function receivesReplies(): bool
    {
        return true;
    }

    public function answersStandardKeywords(): bool
    {
        return true;
    }

    public function verifyInbound(Request $request): bool
    {
        $secret = (string) ($this->config['callback_secret'] ?? '');
        if ($secret === '') {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, (string) $request->header('X-Switchboard-Signature'));
    }

    public function parseInbound(Request $request): ?InboundMessage
    {
        $message = (array) $request->json('message', []);
        $from = SwitchboardClient::phoneFrom($message['address'] ?? null);
        $this->replyTo = $from;
        $this->listenerId = $request->json('listener_id') !== null ? (int) $request->json('listener_id') : null;
        $this->reference = $request->json('reference');

        return $from ? new InboundMessage($from, (string) ($message['body'] ?? '')) : null;
    }

    public function inboundResponse(?string $reply): Response
    {
        $claimed = app(Sms::class)->wasClaimed();

        // The test is done: stop listening instead of letting the listener run out on its own.
        if ($claimed && $this->listenerId && $this->reference === SmsSelfTest::REFERENCE) {
            $this->client->endListener($this->listenerId);
        }

        if ($claimed && filled($reply) && $this->replyTo) {
            $this->client->sendMessage($this->replyTo, $reply);
        }

        // Switchboard shares the number between apps: a text nobody here wanted is passed on.
        return new JsonResponse(['ok' => true, 'claimed' => $claimed]);
    }

    /**
     * A change to someone's consent at the number: they replied YES (agreed) or STOP (opted out).
     * Only people this app already knows are touched, so another app's contacts are ignored.
     */
    public function handleEvent(Request $request, Sms $sms): ?Response
    {
        if ($request->json('type') !== 'consent') {
            return null;
        }

        $phone = SwitchboardClient::phoneFrom($request->json('address'));
        $consent = SmsConsent::forPhone($phone);

        if ($consent) {
            match ($request->json('status')) {
                'agreed' => $sms->confirm($consent, (string) ($request->json('via') ?: 'sms'), sendWelcome: false),
                'opted_out' => $sms->optOut($consent, (string) ($request->json('via') ?: 'sms')),
                default => null,
            };
        }

        return new JsonResponse(['ok' => true]);
    }

    public function consentConfirmed(SmsConsent $consent, string $via): void
    {
        $this->client->confirmConsent($consent->phone, $via, [
            'confirmed_at' => \Sunlit\Foundation\Support\Utc::iso(now()),
            'ip' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    public function consentRevoked(SmsConsent $consent, string $via): void
    {
        $this->client->revokeConsent($consent->phone);
    }

    /**
     * Whether Switchboard should hold replies for the app after this text. An app that registered
     * reply handlers (Sms::onReply) listens for any reply from the number for a while; others
     * hear nothing. Pass 'listen' => false to opt out, true or an array for the default or your own.
     *
     * @return array<string, mixed>|null
     */
    private function listen(mixed $option): ?array
    {
        if ($option === false) {
            return null;
        }

        if (is_array($option)) {
            return $option;
        }

        if ($option !== true && ! app(Sms::class)->hasReplyHandlers()) {
            return null;
        }

        return [
            'type' => 'any',
            'expiry' => 'at',
            'ttl_seconds' => (int) ($this->config['listen_ttl_seconds'] ?? 172800),
        ];
    }
}
