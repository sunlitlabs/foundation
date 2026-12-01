<?php

namespace Sunlit\Foundation\Support;

use InvalidArgumentException;

/**
 * Short "it worked" (or "it didn't") messages that pop up in a corner and go away by
 * themselves, shown by <x-foundation::toasts /> (once, in the layout).
 *
 * - From a Livewire component: use the SendsToasts trait, `$this->toast('Saved.')`.
 * - Before a redirect (controllers, or Livewire redirects): `Toast::flash('Saved.')`; the
 *   next page shows it.
 * - From JavaScript: `window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Saved.' } }))`.
 *
 * Tones: success (the default), error, warning and info. An optional action is a link
 * shown as a button, such as "View".
 */
final class Toast
{
    public const TONES = ['success', 'error', 'warning', 'info'];

    public const SESSION_KEY = 'foundation.toasts';

    /**
     * The toast as the browser event carries it.
     *
     * @param  array{label: string, url: string}|null  $action
     * @return array{message: string, tone: string, action: array{label: string, url: string}|null}
     */
    public static function make(string $message, string $tone = 'success', ?array $action = null): array
    {
        if (! in_array($tone, self::TONES, true)) {
            throw new InvalidArgumentException("Unknown toast tone [{$tone}]. Use one of: ".implode(', ', self::TONES).'.');
        }

        if ($action !== null && (! isset($action['label'], $action['url']) || ! is_string($action['label']) || ! is_string($action['url']))) {
            throw new InvalidArgumentException('A toast action needs a label and a url.');
        }

        return ['message' => $message, 'tone' => $tone, 'action' => $action];
    }

    /**
     * Show a toast on the next page (after a redirect).
     *
     * @param  array{label: string, url: string}|null  $action
     */
    public static function flash(string $message, string $tone = 'success', ?array $action = null): void
    {
        $toast = self::make($message, $tone, $action);
        $session = session();

        $session->flash(self::SESSION_KEY, [...(array) $session->get(self::SESSION_KEY, []), $toast]);
    }

    /**
     * Toasts waiting from the previous request.
     *
     * @return list<array{message: string, tone: string, action: array{label: string, url: string}|null}>
     */
    public static function pending(): array
    {
        return array_values((array) session(self::SESSION_KEY, []));
    }
}
