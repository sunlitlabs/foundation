<?php

namespace Sunlit\Foundation\Extensions;

/**
 * The slice of the hook registry one extension gets, tagged with its key, so its
 * listeners only run where it is enabled.
 */
readonly class ExtensionHooks
{
    public function __construct(private HookRegistry $registry, private string $extension) {}

    public function on(string $hook, callable $callback, int $priority = 10): void
    {
        $this->registry->listen($hook, $callback, $priority, $this->extension);
    }
}
