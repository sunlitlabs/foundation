<?php

namespace Sunlit\Foundation\Sms\Providers;

use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Sunlit\Foundation\Sms\Contracts\SmsProvider;
use Sunlit\Foundation\Sms\InboundMessage;
use Sunlit\Foundation\Sms\PhoneNumber;
use Symfony\Component\HttpFoundation\Response;

/**
 * Free texts through the recipient's carrier email-to-text gateway, sent with the app's mailer.
 * Each send needs the carrier domain as the "gateway" option. Replies come back as email, so
 * people confirm with the link in the text instead of replying YES.
 */
class GatewayProvider implements SmsProvider
{
    /**
     * Carriers' email-to-text domains. US and Canada; AT&T closed its gateway in 2025.
     */
    public const GATEWAYS = [
        'vtext.com' => 'Verizon',
        'tmomail.net' => 'T-Mobile',
        'msg.fi.google.com' => 'Google Fi',
        'vmobl.com' => 'Virgin Mobile',
        'sms.myboostmobile.com' => 'Boost',
        'mymetropcs.com' => 'Metro by T-Mobile',
        'sms.cricketwireless.net' => 'Cricket',
        'text.republicwireless.com' => 'Republic',
        'email.uscc.net' => 'UScellular',
        'txt.bell.ca' => 'Bell (Canada)',
        'pcs.rogers.com' => 'Rogers (Canada)',
        'msg.telus.com' => 'Telus (Canada)',
    ];

    public function send(string $to, string $body, array $options = []): bool
    {
        $gateway = $options['gateway'] ?? null;
        if (! is_string($gateway) || ! array_key_exists($gateway, self::GATEWAYS)) {
            Log::info('SMS: no carrier set for this number, so no text was sent.', ['to' => PhoneNumber::mask($to)]);

            return false;
        }

        // Gateways want the 10-digit national number.
        Mail::raw($body, fn ($mail) => $mail->to(substr($to, -10).'@'.$gateway)->subject(''));

        return true;
    }

    public function receivesReplies(): bool
    {
        return false;
    }

    public function answersStandardKeywords(): bool
    {
        return false;
    }

    public function verifyInbound(Request $request): bool
    {
        return false;
    }

    public function parseInbound(Request $request): ?InboundMessage
    {
        return null;
    }

    public function inboundResponse(?string $reply): Response
    {
        return new HttpResponse('', 204);
    }
}
