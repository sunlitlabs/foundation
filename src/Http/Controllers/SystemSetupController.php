<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Sunlit\Foundation\Settings\SystemSetup;
use Sunlit\Foundation\Support\Toast;

/**
 * System → Setup: the keys and connections that would otherwise live in the environment.
 * Behind the "admin" middleware. Secrets are written but never shown again.
 */
class SystemSetupController extends Controller
{
    public function index(): View
    {
        $groups = SystemSetup::groups();

        return view('foundation::admin.setup', [
            'layout' => SystemAdminController::layout(),
            'available' => SystemSetup::available(),
            'groups' => $groups,
            'state' => collect($groups)->map(fn ($group, $key) => SystemSetup::state($key))->all(),
            'textingUrl' => \Illuminate\Support\Facades\Route::has('foundation.admin.texting') ? route('foundation.admin.texting') : null,
        ]);
    }

    public function save(Request $request, string $group): RedirectResponse
    {
        $this->guard($group);

        SystemSetup::save($group, $request->validate(SystemSetup::rules($group)));

        Toast::flash(__('Saved. :group now uses these settings.', ['group' => SystemSetup::groups()[$group]['label']]));

        return redirect()->route('foundation.admin.setup')->withFragment($group);
    }

    public function clear(string $group): RedirectResponse
    {
        $this->guard($group);

        SystemSetup::clear($group);

        Toast::flash(__('Cleared. :group is back to the environment\'s values.', ['group' => SystemSetup::groups()[$group]['label']]));

        return redirect()->route('foundation.admin.setup')->withFragment($group);
    }

    private function guard(string $group): void
    {
        abort_unless(isset(SystemSetup::groups()[$group]) && SystemSetup::available(), 404);
    }
}
