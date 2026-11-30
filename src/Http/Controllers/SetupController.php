<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Mcp\McpOAuth;
use Sunlit\Foundation\Registration\RegistrationMode;
use Sunlit\Foundation\Settings\SettingsStore;
use Sunlit\Foundation\Setup\SetupState;
use Sunlit\Foundation\Setup\SetupWizard;

/**
 * The one-time setup page (foundation.setup.routes): creates the first account, makes it a
 * system admin through Admins, saves the optional site name and sign-up mode, runs the app's
 * own sections (SetupWizard), signs in, and is gone for good.
 */
class SetupController extends Controller
{
    public function show(SetupState $state, Admins $admins, SetupWizard $wizard): View|RedirectResponse
    {
        if ($redirect = $this->closed($state, $admins)) {
            return $redirect;
        }

        return view('foundation::setup.wizard', [
            'layout' => self::layout(),
            'siteName' => $this->siteNameKey() !== null ? config('app.name') : null,
            'modes' => $this->modes(),
            'defaultMode' => $this->defaultMode()?->value,
            'sections' => $wizard->sections(),
        ]);
    }

    public function store(Request $request, SetupState $state, Admins $admins, SetupWizard $wizard, SettingsStore $settings): RedirectResponse
    {
        if ($redirect = $this->closed($state, $admins)) {
            return $redirect;
        }

        $model = $admins->model();
        $table = (new $model)->getTable();
        $modes = $this->modes();

        $input = $request->validate(array_merge(
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique($table, 'email')],
                'password' => ['required', 'string', 'confirmed', Password::defaults()],
            ],
            $this->siteNameKey() !== null ? ['site_name' => ['required', 'string', 'max:80']] : [],
            $modes !== [] ? ['registration_mode' => ['required', Rule::in(array_map(fn (RegistrationMode $m) => $m->value, $modes))]] : [],
            $wizard->rules(),
        ));

        $admin = DB::transaction(function () use ($input, $model, $table, $admins, $wizard, $settings): Model {
            // Re-check inside the transaction: the first admin wins.
            abort_if($admins->query($model)->lockForUpdate()->exists(), 404);

            /** @var Model $admin */
            $admin = new $model;
            $admin->forceFill([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => Hash::make($input['password']),
            ]);

            if (Schema::hasColumn($table, 'email_verified_at')) {
                $admin->forceFill(['email_verified_at' => now()]);
            }

            $admin->save();
            $admins->grant($admin);

            if (($key = $this->siteNameKey()) !== null) {
                $settings->set($key, $input['site_name']);
            }

            if (($key = config('foundation.setup.registration.key')) && isset($input['registration_mode'])) {
                $settings->set((string) $key, $input['registration_mode']);
            }

            $wizard->save($admin, $input);

            return $admin;
        });

        $state->markComplete();
        Auth::login($admin);
        $request->session()->regenerate();

        return redirect()->to($this->home())->with('status', __('Setup is done. Welcome!'));
    }

    public static function layout(): string
    {
        return McpOAuth::resolveLayout((string) config('foundation.setup.layout', 'guest-layout'));
    }

    /** Setup already ran, or this app can't make admins from here. */
    private function closed(SetupState $state, Admins $admins): ?RedirectResponse
    {
        // Apps that decide admins with their own rule run their own setup.
        abort_if($admins->hasResolver(), 404);

        if (! $state->isComplete()) {
            return null;
        }

        abort_if(config('foundation.setup.close_when_complete', false), 404);

        return redirect()->to($this->home());
    }

    private function home(): string
    {
        $target = (string) config('foundation.setup.redirect', 'dashboard');

        return Route::has($target) ? route($target, absolute: false) : url($target);
    }

    private function siteNameKey(): ?string
    {
        $key = config('foundation.setup.site_name_key');

        return $key ? (string) $key : null;
    }

    /** @return list<RegistrationMode> */
    private function modes(): array
    {
        if (! config('foundation.setup.registration.key')) {
            return [];
        }

        $offered = config('foundation.setup.registration.modes');

        return $offered === null
            ? RegistrationMode::cases()
            : array_values(array_filter(array_map(fn ($m) => $m instanceof RegistrationMode ? $m : RegistrationMode::tryFrom((string) $m), (array) $offered)));
    }

    private function defaultMode(): ?RegistrationMode
    {
        $modes = $this->modes();
        $default = config('foundation.setup.registration.default');
        $default = $default instanceof RegistrationMode ? $default : RegistrationMode::tryFrom((string) $default);

        if ($default !== null && in_array($default, $modes, true)) {
            return $default;
        }

        return in_array(RegistrationMode::default(), $modes, true) ? RegistrationMode::default() : ($modes[0] ?? null);
    }
}
