<?php

namespace Sunlit\Foundation\Ai\Exceptions;

/** The provider did not give a usable answer: bad key, error, outage or timeout. */
class AiProviderFailed extends AiException
{
    protected function userMessage(): string
    {
        return __('AI could not answer just now. Try again later.');
    }
}
