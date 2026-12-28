<?php

namespace Sunlit\Foundation\Ai;

/** One request as the app made it, after defaults. */
final class AiRequest
{
    /**
     * @param  list<AiFile>  $files
     * @param  array<string, mixed>|null  $schema
     */
    public function __construct(
        public readonly string $prompt,
        public readonly array $files = [],
        public readonly ?array $schema = null,
        public readonly ?string $instructions = null,
        public readonly mixed $person = null,
        public readonly mixed $tenant = null,
        public readonly int $maxOutputTokens = 4096,
    ) {}
}
