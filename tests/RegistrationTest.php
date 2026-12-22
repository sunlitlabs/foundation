<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Schema;
use Sunlit\Foundation\Admin\HasAdminFlag;
use Sunlit\Foundation\Registration\Concerns\HasApproval;
use Sunlit\Foundation\Registration\Registration;
use Sunlit\Foundation\Registration\RegistrationMode;
use Sunlit\Foundation\Settings\SettingsStore;

class ApprovingUser extends Authenticatable
{
    use HasAdminFlag, HasApproval;

    protected $table = 'users';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_admin' => 'boolean'];
    }
}

class RegistrationTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('app.name', 'Fallback');
        $app['config']->set('foundation.setup.site_name_key', 'site.name');
        $app['config']->set('foundation.setup.registration.key', 'registration.mode');
        $app['config']->set('foundation.setup.registration.modes', ['open', 'approval', 'closed']);
        $app['config']->set('foundation.setup.registration.default', 'closed');
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function ($table) {
                $table->string('key')->primary();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('users', 'approved_at')) {
            Schema::table('users', fn ($table) => $table->timestamp('approved_at')->nullable());
        }
    }

    public function test_a_fresh_install_uses_the_configured_default_and_the_app_name(): void
    {
        $registration = app(Registration::class);

        $this->assertSame('Fallback', $registration->name());
        $this->assertSame(RegistrationMode::Closed, $registration->mode());
        $this->assertFalse($registration->open());
        $this->assertFalse($registration->approvalRequired());
    }

    public function test_the_saved_name_and_mode_are_used_and_a_mode_the_app_does_not_offer_counts_as_the_default(): void
    {
        $registration = app(Registration::class);

        $registration->setName('Print Room');
        $registration->setMode(RegistrationMode::Approval);

        $this->assertSame('Print Room', $registration->name());
        $this->assertTrue($registration->open());
        $this->assertTrue($registration->approvalRequired());

        app(SettingsStore::class)->set('registration.mode', 'invite');
        $this->assertSame(RegistrationMode::Closed, $registration->mode(), 'invite only is not offered here');

        app(SettingsStore::class)->set('registration.mode', 'nonsense');
        $this->assertSame(RegistrationMode::Closed, $registration->mode());
    }

    public function test_without_a_default_the_safe_choice_is_invite_only_or_the_first_offered_mode(): void
    {
        config(['foundation.setup.registration.default' => null, 'foundation.setup.registration.modes' => null]);
        $this->assertSame(RegistrationMode::InviteOnly, app(Registration::class)->mode());

        config(['foundation.setup.registration.modes' => ['open', 'closed']]);
        $this->assertSame(RegistrationMode::Open, app(Registration::class)->default());
    }

    public function test_has_approval_treats_admins_as_approved_and_approves_once(): void
    {
        $pending = ApprovingUser::query()->create(['name' => 'Ann', 'email' => 'ann@example.test', 'password' => 'x']);
        $admin = ApprovingUser::query()->create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => 'x', 'is_admin' => true]);

        $this->assertFalse($pending->isApproved());
        $this->assertTrue($admin->isApproved());
        $this->assertSame(1, ApprovingUser::query()->pendingApproval()->whereKey($pending->getKey())->count());

        $pending->approve();
        $first = $pending->fresh()->approved_at;

        $this->assertTrue($pending->fresh()->isApproved());
        $this->assertInstanceOf(\Carbon\CarbonInterface::class, $first);
        $this->assertSame(1, ApprovingUser::query()->approved()->whereKey($pending->getKey())->count());

        $this->travel(5)->minutes();
        $pending->fresh()->approve();
        $this->assertEquals($first, $pending->fresh()->approved_at, 'keeps the first approval date');
    }

    public function test_the_site_page_edits_the_name_and_mode_for_people_who_may_set_up_the_site(): void
    {
        $admin = $this->makeUser(['is_admin' => true]);

        $this->actingAs($this->makeUser())->get('/admin/system/site')->assertNotFound();

        $this->actingAs($admin)->get('/admin/system')->assertOk()->assertSee('/admin/system/site', false);
        $this->actingAs($admin)->get('/admin/system/site')->assertOk()->assertSee('Site name')->assertSee('Who may create an account?')->assertSee('Closed');

        $this->actingAs($admin)->post('/admin/system/site', ['site_name' => 'Print Room', 'registration_mode' => 'approval'])->assertRedirect('/admin/system/site');
        $this->assertSame('Print Room', app(Registration::class)->name());
        $this->assertSame(RegistrationMode::Approval, app(Registration::class)->mode());

        $this->actingAs($admin)->post('/admin/system/site', ['site_name' => 'X', 'registration_mode' => 'invite'])->assertSessionHasErrors('registration_mode');
        $this->actingAs($admin)->post('/admin/system/site', ['site_name' => '', 'registration_mode' => 'open'])->assertSessionHasErrors('site_name');
    }

    public function test_sms_consent_text_and_mcp_panels_use_the_site_name_and_big_targets(): void
    {
        $this->app->make(SettingsStore::class)->set('site.name', 'Printshop');
        config(['foundation.sms.program' => null]);
        $this->assertStringContainsString('Printshop', $this->app->make(\Sunlit\Foundation\Sms\Sms::class)->disclosure());

        $html = view('foundation::components.mcp-connect', ['url' => 'https://x.test/mcp', 'oauth' => true])->render();
        $this->assertStringNotContainsString('uppercase', $html);
        $this->assertStringNotContainsString('min-h-9', $html);
    }

    public function test_profile_page_badges_stay_on_one_line_and_this_device_is_a_section_heading(): void
    {
        $html = view('foundation::components.mcp-connect', ['url' => 'https://x.test/mcp', 'oauth' => true])->render();
        $this->assertStringContainsString('<span class="flex shrink-0 items-center gap-2 whitespace-nowrap">', $html);

        $this->blade('<x-foundation::push-device />')->assertSee('<h2 class="text-base font-semibold text-gray-900">', false);
        $this->blade('<x-foundation::push-device level="h3" />')->assertSee('<h3 class="text-sm font-semibold text-gray-900">', false);
    }
}
