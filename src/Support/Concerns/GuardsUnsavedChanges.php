<?php

namespace Sunlit\Foundation\Support\Concerns;

use Sunlit\Foundation\Support\UnsavedChanges;

/**
 * For Livewire components with a form guarded by `x-unsaved`: call `$this->markSaved()` once the
 * save has worked (after validate() and the write), and in a deliberate cancel or discard action.
 * The guard then counts the form as clean again. A failed validation throws before markSaved(),
 * so the form stays unsaved and leaving still asks. Pass a name to clean only the guard written
 * as `x-unsaved="name"`; without one, every guard inside this component is cleaned.
 * Uses the component's own dispatch(), so the package does not depend on Livewire.
 */
trait GuardsUnsavedChanges
{
    public function markSaved(?string $form = null): void
    {
        $id = method_exists($this, 'getId') ? $this->getId() : null;

        $this->dispatch(UnsavedChanges::EVENT, ...UnsavedChanges::payload($id, $form));
    }
}
