<?php

namespace Sunlit\Foundation\Ai\Exceptions;

/** AI is not turned on or not set up. */
class AiUnavailable extends AiException
{
    protected function userMessage(): string
    {
        return __('AI is not available right now.');
    }
}
