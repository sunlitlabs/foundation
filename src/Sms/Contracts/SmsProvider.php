<?php

namespace Sunlit\Foundation\Sms\Contracts;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Sunlit\Foundation\Sms\InboundMessage;

/**
 * One SMS service (Twilio, a carrier email gateway, the log). Swap providers in
 * config('foundation.sms.driver'), or add one with app(SmsManager::class)->extend('name', fn () => ...).
 * Nothing outside the provider knows which service is in use.
 */
interface SmsProvider
{
    /**
     * Hand one text to the service. $to is E.164. Returns whether it was accepted; failures are
     * logged, never thrown. $options are provider-specific (the gateway driver reads "gateway").
     *
     * @param  array<string, mixed>  $options
     */
    public function send(string $to, string $body, array $options = []): bool;

    /** Whether this provider can receive replies (so "Reply YES" works, not only the link). */
    public function receivesReplies(): bool;

    /**
     * Whether the service itself answers STOP, START and HELP (Twilio does by default), so the
     * app records them without replying a second time.
     */
    public function answersStandardKeywords(): bool;

    /** Check that an inbound webhook really came from the service (signature, secret). */
    public function verifyInbound(Request $request): bool;

    /** The sender and text of an inbound webhook, or null when it isn't a message. */
    public function parseInbound(Request $request): ?InboundMessage;

    /** The webhook's HTTP answer, carrying $reply as a text back when the service supports it. */
    public function inboundResponse(?string $reply): Response;
}
