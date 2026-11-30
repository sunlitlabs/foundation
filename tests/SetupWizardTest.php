<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Admin\CannotChangeAdmin;
use Sunlit\Foundation\Settings\SettingsStore;
use Sunlit\Foundation\Setup\SetupState;
use Sunlit\Foundation\Setup\SetupWizard;

class SetupWizardTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.setup.routes', true);
        $app['config']->set('foundation.setup.site_name_key', 'site.name');
        $app['config']->set('foundation.setup.registration.key', 'registration.mode');
        $app['config']->set('foundation.setup.registration.modes', ['open', 'approval', 'closed']);
        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function defineRoutes($router): void
    {
        $router->middleware(['web', 'foundation.setup'])->group(function ($router) {
            $router->get('/dashboard', fn () => 'dashboard for '.Auth::user()?->name)->name('dashboard');
        });
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(SetupState::class)->reset();
    }

    /** @return array<string, string> */
    private function answers(array $overrides = []): array
    {
        return $overrides + [
            'site_name' => 'Example Prints',
            'name' => 'Ann Admin',
            'email' => 'ann@example.test',
            'password' => 'a-long-password',
            'password_confirmation' => 'a-long-password',
            'registration_mode' => 'approval',
        ];
    }

    public function test_the_first_account_becomes_a_system_admin_and_setup_closes(): void
    {
        $this->get('/dashboard')->assertRedirect('/setup');
        $this->get('/setup')->assertOk()
            ->assertSee('Welcome to')
            ->assertSee('Site name')
            ->assertSee('Open, admin approves')
            ->assertDontSee('Invite only');

        $this->post('/setup', $this->answers())->assertRedirect('/dashboard');

        $ann = User::query()->sole();
        $this->assertTrue(app(Admins::class)->check($ann));
        $this->assertAuthenticatedAs($ann);
        $this->assertSame('Example Prints', app(SettingsStore::class)->get('site.name'));
        $this->assertSame('approval', app(SettingsStore::class)->get('registration.mode'));
        $this->assertTrue(app(SetupState::class)->isComplete());

        // Done: the page sends people home, and a second admin can't be made from it.
        $this->get('/setup')->assertRedirect('/dashboard');
        $this->post('/setup', $this->answers(['email' => 'eve@example.test']))->assertRedirect('/dashboard');
        $this->assertSame(1, User::query()->count());

        config(['foundation.setup.close_when_complete' => true]);
        $this->get('/setup')->assertNotFound();
    }

    public function test_answers_are_validated_and_modes_the_app_does_not_offer_are_refused(): void
    {
        $this->post('/setup', $this->answers(['registration_mode' => 'invite', 'password_confirmation' => 'nope', 'email' => 'not-an-email']))
            ->assertSessionHasErrors(['registration_mode', 'password', 'email']);

        $this->assertSame(0, User::query()->count());
        $this->assertFalse(app(SetupState::class)->isComplete());
    }

    public function test_apps_add_their_own_questions(): void
    {
        $dir = sys_get_temp_dir().'/foundation-setup-'.uniqid();
        mkdir($dir.'/setup', 0777, true);
        file_put_contents($dir.'/setup/units.blade.php', '<label>Units for {{ $site }}, step {{ $step }} <input name="units"></label>');
        app('view')->addLocation($dir);

        $saved = [];
        app(SetupWizard::class)
            ->section('setup.units', ['units' => ['required', 'in:mm,in']], function (Model $admin, array $input) use (&$saved) {
                $saved['units'] = $input['units'];
            }, ['site' => 'Example'])
            ->afterSetup(function (Model $admin) use (&$saved) {
                $saved['admin'] = $admin->email;
            });

        $this->get('/setup')->assertSee('Units for Example, step 4');
        $this->post('/setup', $this->answers())->assertSessionHasErrors('units');
        $this->post('/setup', $this->answers(['units' => 'mm']))->assertRedirect('/dashboard');

        $this->assertSame(['units' => 'mm', 'admin' => 'ann@example.test'], $saved);
    }

    public function test_questions_are_optional_and_apps_with_their_own_admin_rule_are_refused(): void
    {
        config(['foundation.setup.site_name_key' => null, 'foundation.setup.registration.key' => null]);

        $this->get('/setup')->assertOk()->assertDontSee('Site name')->assertDontSee('Who can sign up?');
        $this->post('/setup', ['name' => 'Ann', 'email' => 'ann@example.test', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])
            ->assertRedirect('/dashboard');
        $this->assertNull(app(SettingsStore::class)->get('site.name'));

        app(SetupState::class)->reset();
        User::query()->delete();
        app(Admins::class)->resolveUsing(fn ($u) => $u->role === 'owner');
        $this->get('/setup')->assertNotFound();
    }

    public function test_grant_and_revoke_keep_an_admin_and_respect_custom_rules(): void
    {
        $admins = app(Admins::class);
        $ann = $this->makeUser();
        $bob = $this->makeUser();

        $admins->grant($ann);
        $this->assertTrue((bool) $ann->fresh()->is_admin);

        try {
            $admins->revoke($ann);
            $this->fail('the last admin was removed');
        } catch (CannotChangeAdmin $e) {
            $this->assertStringContainsString('at least one', $e->getMessage());
        }

        $admins->grant($bob);
        $this->expectException(CannotChangeAdmin::class);
        $admins->revoke($ann, $ann);
    }
}
