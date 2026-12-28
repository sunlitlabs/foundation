<?php

namespace Sunlit\Foundation\Ai\Exceptions;

/** Too many requests, here or at the provider. Try again shortly. */
class AiRateLimited extends AiException
{
    protected function userMessage(): string
    {
        return __('Too many AI requests at once. Try again in a minute.');
    }
}
