<?php

namespace Sunlit\Foundation\Ai\Exceptions;

/** The text or files are over the size limits. */
class AiTooLarge extends AiException
{
    protected function userMessage(): string
    {
        return __('That is too large for AI to read. Try a smaller or shorter file.');
    }
}
