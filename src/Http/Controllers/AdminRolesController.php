<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Admin\CannotChangeAdmin;

/**
 * Admin → Roles: the levels of admin, what each may do, and new ones. Needs the roles.manage
 * ability (System Admin by default). Roles defined in code are shown but changed in code.
 */
class AdminRolesController extends Controller
{
    public function index(AdminRoles $roles): View
    {
        abort_unless($roles->enabled(), 404);

        return view('foundation::admin.roles', [
            'layout' => SystemAdminController::layout(),
            'roles' => $roles,
            'tree' => $roles->tree(),
            'catalog' => $roles->catalog(),
        ]);
    }

    public function store(Request $request, AdminRoles $roles): RedirectResponse
    {
        abort_unless($roles->enabled(), 404);

        try {
            $role = $roles->saveCustom($this->validated($request));
        } catch (CannotChangeAdmin $e) {
            return back()->withInput()->withErrors(['roles' => $e->getMessage()]);
        }

        return redirect()->route('foundation.admin.roles')->with('status', __(':role is ready to give to people.', ['role' => $role->label]));
    }

    public function update(Request $request, AdminRoles $roles, string $role): RedirectResponse
    {
        abort_unless($roles->enabled(), 404);

        try {
            $saved = $roles->saveCustom($this->validated($request), $role);
        } catch (CannotChangeAdmin $e) {
            return back()->withErrors(['roles' => $e->getMessage()]);
        }

        return redirect()->route('foundation.admin.roles')->with('status', __(':role is saved.', ['role' => $saved->label]));
    }

    public function destroy(AdminRoles $roles, string $role): RedirectResponse
    {
        abort_unless($roles->enabled(), 404);

        try {
            $roles->deleteCustom($role);
        } catch (CannotChangeAdmin $e) {
            return back()->withErrors(['roles' => $e->getMessage()]);
        }

        return redirect()->route('foundation.admin.roles')->with('status', __('The role is deleted.'));
    }

    /**
     * @return array{label: string, description: ?string, reports_to: ?string, abilities: list<string>}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:300'],
            'reports_to' => ['nullable', 'string', 'max:64'],
            'abilities' => ['nullable', 'array'],
            'abilities.*' => ['string', 'max:64'],
        ]);

        return [
            'label' => $data['label'],
            'description' => $data['description'] ?? null,
            'reports_to' => $data['reports_to'] ?? null,
            'abilities' => array_values($data['abilities'] ?? []),
        ];
    }
}
