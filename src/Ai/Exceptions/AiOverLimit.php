<?php

namespace Sunlit\Foundation\Ai\Exceptions;

/** A monthly limit (person, tenant or the whole install) does not allow this request. Nothing was sent. */
class AiOverLimit extends AiException
{
    protected function userMessage(): string
    {
        return __('The AI limit for this month has been reached.');
    }
}
