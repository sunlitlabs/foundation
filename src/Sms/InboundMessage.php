<?php

namespace Sunlit\Foundation\Sms;

/**
 * A text someone sent to the app's number.
 */
final class InboundMessage
{
    public function __construct(
        public readonly string $from,
        public readonly string $body,
    ) {}

    /** The whole text, trimmed. */
    public function text(): string
    {
        return trim($this->body);
    }

    /** The first word, upper-cased and stripped of punctuation: "yes!" is YES. */
    public function keyword(): string
    {
        $word = strtok(trim($this->body), " \t\r\n") ?: '';

        return strtoupper((string) preg_replace('/[^\pL\pN]/u', '', $word));
    }
}
