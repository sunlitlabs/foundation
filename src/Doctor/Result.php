<?php

namespace Sunlit\Foundation\Doctor;

final readonly class Result
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    private function __construct(public string $status, public string $message = '') {}

    public static function ok(string $message = ''): self
    {
        return new self(self::OK, $message);
    }

    public static function warn(string $message): self
    {
        return new self(self::WARN, $message);
    }

    public static function fail(string $message = ''): self
    {
        return new self(self::FAIL, $message);
    }
}
