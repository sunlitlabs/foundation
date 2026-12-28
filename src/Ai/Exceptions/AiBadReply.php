<?php

namespace Sunlit\Foundation\Ai\Exceptions;

/** The provider answered, but cut off, refused, or not in the asked shape. These calls are usually billed. */
class AiBadReply extends AiProviderFailed
{
    protected function userMessage(): string
    {
        return __('AI did not give a usable answer. Try again, or use a clearer file.');
    }
}
