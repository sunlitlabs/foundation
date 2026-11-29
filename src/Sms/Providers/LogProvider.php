<?php

namespace Sunlit\Foundation\Sms\Providers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Sunlit\Foundation\Sms\Contracts\SmsProvider;
use Sunlit\Foundation\Sms\InboundMessage;
use Sunlit\Foundation\Sms\PhoneNumber;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes texts to the log instead of sending them: the default, for development and tests.
 * Its webhook takes From/Body form fields, so replies can be tried with curl when
 * foundation.sms.log.inbound_secret is set (sent as the X-Sms-Secret header).
 */
class LogProvider implements SmsProvider
{
    /** @var list<array{to: string, body: string}> Texts "sent" in this process, for tests. */
    public array $sent = [];

    /** @param array<string, mixed> $config */
    public function __construct(private array $config = []) {}

    public function send(string $to, string $body, array $options = []): bool
    {
        $this->sent[] = ['to' => $to, 'body' => $body];
        Log::info('SMS (log driver): '.$body, ['to' => PhoneNumber::mask($to)]);

        return true;
    }

    public function receivesReplies(): bool
    {
        return true;
    }

    public function answersStandardKeywords(): bool
    {
        return false;
    }

    public function verifyInbound(Request $request): bool
    {
        $secret = (string) ($this->config['inbound_secret'] ?? '');

        return $secret !== '' && hash_equals($secret, (string) $request->header('X-Sms-Secret'));
    }

    public function parseInbound(Request $request): ?InboundMessage
    {
        $from = PhoneNumber::normalize($request->input('From'));

        return $from ? new InboundMessage($from, (string) $request->input('Body', '')) : null;
    }

    public function inboundResponse(?string $reply): Response
    {
        return new JsonResponse(['reply' => $reply]);
    }
}
