<?php

namespace Sunlit\Foundation\Sms\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Sunlit\Foundation\Sms\Contracts\SmsProvider;
use Sunlit\Foundation\Sms\InboundMessage;
use Sunlit\Foundation\Sms\PhoneNumber;
use Symfony\Component\HttpFoundation\Response;

/**
 * Twilio Programmable Messaging. Sends from a Messaging Service (preferred: it carries the A2P
 * 10DLC campaign) or a single number. Point the number's "A message comes in" webhook at
 * POST /sms/inbound; requests are checked against X-Twilio-Signature.
 */
class TwilioProvider implements SmsProvider
{
    /** @param array{sid?: ?string, token?: ?string, from?: ?string, messaging_service_sid?: ?string, verify_signature?: bool} $config */
    public function __construct(private array $config = []) {}

    public function send(string $to, string $body, array $options = []): bool
    {
        $sid = $this->config['sid'] ?? null;
        $token = $this->config['token'] ?? null;
        $service = $this->config['messaging_service_sid'] ?? null;
        $from = $this->config['from'] ?? null;

        if (! $sid || ! $token || (! $service && ! $from)) {
            Log::warning('SMS: Twilio is not configured (TWILIO_SID, TWILIO_TOKEN, and TWILIO_MESSAGING_SERVICE_SID or TWILIO_FROM).');

            return false;
        }

        $payload = ['To' => $to, 'Body' => $body] + ($service ? ['MessagingServiceSid' => $service] : ['From' => $from]);

        try {
            Http::asForm()->withBasicAuth($sid, $token)->timeout(10)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", $payload)
                ->throw();
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('SMS: Twilio send failed.', ['to' => PhoneNumber::mask($to), 'error' => $exception->getMessage()]);

            return false;
        }

        return true;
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
        if (($this->config['verify_signature'] ?? true) === false) {
            return true;
        }

        $token = (string) ($this->config['token'] ?? '');
        $signature = (string) $request->header('X-Twilio-Signature');

        return $token !== '' && $signature !== ''
            && hash_equals(self::signature($token, $request->fullUrl(), $request->post()), $signature);
    }

    /**
     * Twilio's request signature: the full URL followed by each POST field name and value,
     * sorted by name, HMAC-SHA1 with the auth token, base64.
     *
     * @param  array<string, mixed>  $params
     */
    public static function signature(string $token, string $url, array $params): string
    {
        ksort($params);
        $data = $url;
        foreach ($params as $key => $value) {
            $data .= $key.(is_array($value) ? implode('', $value) : $value);
        }

        return base64_encode(hash_hmac('sha1', $data, $token, true));
    }

    public function parseInbound(Request $request): ?InboundMessage
    {
        $from = PhoneNumber::normalize($request->input('From'));

        return $from ? new InboundMessage($from, (string) $request->input('Body', '')) : null;
    }

    public function inboundResponse(?string $reply): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><Response>'
            .($reply !== null && $reply !== '' ? '<Message>'.htmlspecialchars($reply, ENT_XML1).'</Message>' : '')
            .'</Response>';

        return new HttpResponse($xml, 200, ['Content-Type' => 'text/xml']);
    }
}
