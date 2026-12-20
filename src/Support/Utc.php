<?php

namespace Sunlit\Foundation\Support;

use DateTimeInterface;

/** Times published in JSON, API and MCP output: ISO 8601 in UTC with a Z, whatever zone the value carries. */
class Utc
{
    public static function iso(?DateTimeInterface $time): ?string
    {
        return $time === null ? null : \Carbon\CarbonImmutable::instance($time)->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
