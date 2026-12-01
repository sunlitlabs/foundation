<?php

namespace Sunlit\Foundation\Support\Concerns;

use Sunlit\Foundation\Support\Toast;

/**
 * For Livewire components: `$this->toast('Bought a rope.')` pops a toast up through
 * <x-foundation::toasts />. Uses the component's own dispatch(), so the package does not
 * depend on Livewire. When the component redirects, use Toast::flash() instead.
 */
trait SendsToasts
{
    /**
     * @param  array{label: string, url: string}|null  $action
     */
    public function toast(string $message, string $tone = 'success', ?array $action = null): void
    {
        $this->dispatch('toast', ...Toast::make($message, $tone, $action));
    }
}
