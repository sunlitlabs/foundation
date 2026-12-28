<?php

namespace Sunlit\Foundation\Ai\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Every way an AI request can fail. getMessage() is safe to show to the person who asked;
 * $detail is for logs and admins, and never holds a key, prompt or file.
 */
abstract class AiException extends RuntimeException
{
    public function __construct(?string $message = null, public readonly ?string $detail = null, ?Throwable $previous = null)
    {
        parent::__construct($message ?? $this->userMessage(), 0, $previous);
    }

    abstract protected function userMessage(): string;
}
