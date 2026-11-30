<?php

namespace Sunlit\Foundation\Setup;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * The one-time setup page (foundation.setup.routes). It always creates the first account and
 * makes it a system admin; apps add their own questions here, in a service provider:
 *
 *   app(SetupWizard::class)->section('setup.units', ['units' => ['required', 'in:mm,in']],
 *       fn (Model $admin, array $input) => Site::set('display.units', $input['units']));
 *
 * Each section is a Blade view rendered inside the form (it gets $old, the previous input),
 * its validation rules, and a callback that runs in the same transaction as the account.
 */
class SetupWizard
{
    /** @var list<array{view: string, rules: array<string, mixed>, save: ?Closure, data: array<string, mixed>}> */
    private array $sections = [];

    /** @var list<Closure(Model, array<string, mixed>): void> */
    private array $after = [];

    /**
     * @param  array<string, mixed>  $rules
     * @param  (Closure(Model, array<string, mixed>): void)|null  $save
     * @param  array<string, mixed>  $data  extra variables for the view
     */
    public function section(string $view, array $rules = [], ?Closure $save = null, array $data = []): static
    {
        $this->sections[] = ['view' => $view, 'rules' => $rules, 'save' => $save, 'data' => $data];

        return $this;
    }

    /**
     * Run after the admin exists and every section saved (still inside the transaction).
     *
     * @param  Closure(Model, array<string, mixed>): void  $callback
     */
    public function afterSetup(Closure $callback): static
    {
        $this->after[] = $callback;

        return $this;
    }

    /** @return list<array{view: string, rules: array<string, mixed>, save: ?Closure, data: array<string, mixed>}> */
    public function sections(): array
    {
        return $this->sections;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge([], ...array_column($this->sections, 'rules'));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function save(Model $admin, array $input): void
    {
        foreach ($this->sections as $section) {
            if ($section['save'] !== null) {
                ($section['save'])($admin, $input);
            }
        }

        foreach ($this->after as $callback) {
            $callback($admin, $input);
        }
    }
}
