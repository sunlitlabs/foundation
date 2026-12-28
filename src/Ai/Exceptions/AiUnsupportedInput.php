<?php

namespace Sunlit\Foundation\Ai\Exceptions;

/** A file of a kind the provider cannot read. Nothing was sent. */
class AiUnsupportedInput extends AiException
{
    protected function userMessage(): string
    {
        return __('That kind of file can\'t be read. Use a JPEG, PNG, WebP or GIF image, or a PDF.');
    }
}
