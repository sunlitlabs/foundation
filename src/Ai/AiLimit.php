<?php

namespace Sunlit\Foundation\Ai;

/** A monthly limit: a number of requests, an estimated cost in USD, or both. Null is no limit. */
final class AiLimit
{
    public function __construct(
        public readonly ?int $requests = null,
        public readonly ?float $cost = null,
    ) {}
}
