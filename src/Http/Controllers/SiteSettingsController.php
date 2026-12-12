<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Sunlit\Foundation\Invitations\Invitations;
use Sunlit\Foundation\Registration\Registration;
use Sunlit\Foundation\Registration\RegistrationMode;
use Sunlit\Foundation\Support\Toast;

/**
 * Admin → Site: the site name and who may sign up. Reads and writes through `Registration`,
 * so it only shows what the app keeps (`foundation.setup.site_name_key`, `…registration.key`).
 */
class SiteSettingsController extends Controller
{
    public function show(Registration $registration): View
    {
        abort_unless(self::available(), 404);

        return view('foundation::admin.site', [
            'layout' => SystemAdminController::layout(),
            'registration' => $registration,
            'name' => $registration->name(),
            'mode' => $registration->mode(),
            'modes' => $registration->managesMode() ? $registration->offered() : [],
            'invitations' => app(Invitations::class),
        ]);
    }

    public function save(Request $request, Registration $registration): RedirectResponse
    {
        abort_unless(self::available(), 404);

        $rules = [];

        if ($registration->managesName()) {
            $rules['site_name'] = ['required', 'string', 'max:80'];
        }

        if ($registration->managesMode()) {
            $rules['registration_mode'] = ['required', Rule::in(array_map(fn (RegistrationMode $mode) => $mode->value, $registration->offered()))];
        }

        $invitations = app(Invitations::class);

        if ($invitations->enabled()) {
            $rules['inviters'] = ['sometimes', 'required', Rule::in([Invitations::ADMINS, Invitations::MEMBERS])];
            $rules['invite_limit'] = ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000'];
        }

        $input = $request->validate($rules);

        if ($invitations->enabled()) {
            if (isset($input['inviters'])) {
                $invitations->setInviters($input['inviters']);
            }
            if (array_key_exists('invite_limit', $input)) {
                $invitations->setLimit((int) $input['invite_limit']);
            }
            // An unticked box sends nothing, so the form says when the box was on it.
            if ($request->has('guest_accounts_shown')) {
                $invitations->setGuestsMayUpgrade($request->boolean('guest_accounts'));
            }
        }

        if (isset($input['site_name'])) {
            $registration->setName($input['site_name']);
        }

        if (isset($input['registration_mode'])) {
            $registration->setMode(RegistrationMode::from($input['registration_mode']));
        }

        Toast::flash(__('Saved.'));

        return redirect()->route('foundation.admin.site');
    }

    /** Whether the app keeps a site name or a sign-up mode for this page to edit. */
    public static function available(): bool
    {
        return config('foundation.admin.site_page', true)
            && (config('foundation.setup.site_name_key') || config('foundation.setup.registration.key') || config('foundation.invitations.enabled'));
    }
}
