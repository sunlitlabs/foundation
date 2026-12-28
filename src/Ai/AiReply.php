<?php

namespace Sunlit\Foundation\Ai;

/** An answer: the text, and when a schema was asked for, the data matching it. */
final class AiReply
{
    /** @param  array<string, mixed>|null  $data */
    public function __construct(
        public readonly string $text,
        public readonly ?array $data = null,
        public readonly string $provider = 'fake',
        public readonly string $model = 'fake',
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly float $cost = 0.0,
    ) {}
}
