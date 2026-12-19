<?php

namespace Sunlit\Foundation\Support;

/**
 * The unsaved-changes guard: <x-foundation::unsaved-changes /> once in the layout, `x-unsaved` on
 * each form or editor, and Concerns\GuardsUnsavedChanges (`$this->markSaved()`) in Livewire.
 * The browser side lives in the component; this class holds what both sides share.
 */
final class UnsavedChanges
{
    /** The browser event that marks a guarded form clean (saved, or discarded on purpose). */
    public const EVENT = 'foundation-unsaved-saved';

    /**
     * The wording, translatable through the app's lang files.
     *
     * @return array{title: string, message: string, stay: string, leave: string}
     */
    public static function wording(): array
    {
        return [
            'title' => __('Unsaved changes'),
            'message' => __('You have unsaved changes. Leave without saving?'),
            'stay' => __('Stay on this page'),
            'leave' => __('Leave without saving'),
        ];
    }

    /**
     * The event's payload: which Livewire component saved and, optionally, which named guard.
     *
     * @return array{component: string|null, form: string|null}
     */
    public static function payload(?string $component, ?string $form = null): array
    {
        return ['component' => $component, 'form' => $form];
    }
}
