<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Blade;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Support\AppVersion;

class SystemAdminTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('foundation.version.app', null);
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
        $router->get('/app-settings', fn () => 'settings')->name('app.settings');
    }

    protected function tearDown(): void
    {
        AppVersion::flush();
        parent::tearDown();
    }

    public function test_only_system_admins_reach_the_system_pages(): void
    {
        $this->get('/admin/system')->assertRedirect('/login');
        $this->actingAs($this->makeUser())->get('/admin/system')->assertNotFound();
        $this->actingAs($this->makeUser())->get('/admin/system/users')->assertNotFound();

        app(Admins::class)->link('Site settings', 'app.settings', 'Sign-ups and mail.');
        $admin = $this->makeUser(['is_admin' => true]);

        $this->actingAs($admin)->get('/admin/system')
            ->assertOk()
            ->assertSee('Users and system admins')
            ->assertSee('Site settings')
            ->assertSee(url('/app-settings'), false)
            ->assertSee('Health checks')
            ->assertDontSee('Application key', false)
            ->assertSee(PHP_VERSION);
    }

    public function test_admins_grant_and_remove_system_admin_but_never_the_last_or_their_own(): void
    {
        $ann = $this->makeUser(['name' => 'Ann', 'is_admin' => true]);
        $bob = $this->makeUser(['name' => 'Bob']);

        $this->actingAs($ann)->get('/admin/system/users?q=bo')->assertOk()->assertSee('Bob')->assertDontSee('Ann (you)');

        $this->actingAs($ann)->post("/admin/system/users/{$bob->id}/admin")->assertSessionHas('status');
        $this->assertTrue((bool) $bob->fresh()->is_admin);

        $this->actingAs($ann)->post("/admin/system/users/{$ann->id}/admin")->assertSessionHasErrors('users');
        $this->assertTrue((bool) $ann->fresh()->is_admin, 'you cannot demote yourself');

        $this->actingAs($bob->fresh())->post("/admin/system/users/{$ann->id}/admin");
        $this->assertFalse((bool) $ann->fresh()->is_admin);

        $this->actingAs($ann->fresh())->post("/admin/system/users/{$bob->id}/admin")->assertNotFound();
        $this->assertTrue((bool) $bob->fresh()->is_admin);
    }

    public function test_an_app_with_its_own_admin_rule_cannot_toggle_from_the_page(): void
    {
        app(Admins::class)->resolveUsing(fn ($u) => $u->role === 'owner');
        $owner = $this->makeUser(['role' => 'owner']);
        $other = $this->makeUser();

        $this->actingAs($owner)->get('/admin/system/users')->assertOk()->assertSee('its own rule')->assertDontSee('Make system admin');
        $this->actingAs($owner)->post("/admin/system/users/{$other->id}/admin")->assertNotFound();
        $this->artisan('foundation:admin', ['email' => $other->email])->assertFailed();
    }

    public function test_apps_can_hide_the_users_card_and_theme_the_badges(): void
    {
        $admin = $this->makeUser(['is_admin' => true]);
        config(['foundation.admin.users_link' => false]);
        $this->actingAs($admin)->get('/admin/system')->assertOk()->assertDontSee('Users and system admins');

        $this->assertStringContainsString('bg-gray-100', Blade::render('<x-foundation::badge>Admin</x-foundation::badge>'));

        $dir = sys_get_temp_dir().'/foundation-badge-'.uniqid();
        mkdir($dir.'/components', 0777, true);
        file_put_contents($dir.'/components/badge.blade.php', '@props([\'tone\' => \'brand\'])<span class="app-badge-{{ $tone }}">{{ $slot }}</span>');
        app('view')->addLocation($dir);

        $this->actingAs($admin)->get('/admin/system/users')->assertSee('app-badge-brand', false)->assertDontSee('bg-indigo-50', false);
    }

    public function test_the_command_grants_lists_and_revokes_but_keeps_one_admin(): void
    {
        $ann = $this->makeUser(['email' => 'ann@example.test']);
        $bob = $this->makeUser(['email' => 'bob@example.test']);

        $this->artisan('foundation:admin', ['email' => 'nobody@example.test'])->assertFailed();
        $this->artisan('foundation:admin', ['email' => 'ann@example.test'])->expectsOutputToContain('is now a system admin')->assertSuccessful();
        $this->assertTrue((bool) $ann->fresh()->is_admin);

        $this->artisan('foundation:admin', ['email' => 'ann@example.test', '--revoke' => true])->expectsOutputToContain('last system admin')->assertFailed();

        $this->artisan('foundation:admin', ['email' => 'bob@example.test'])->assertSuccessful();
        $this->artisan('foundation:admin', ['--list' => true])->expectsOutputToContain('bob@example.test')->assertSuccessful();
        $this->artisan('foundation:admin', ['email' => 'ann@example.test', '--revoke' => true])->assertSuccessful();
        $this->assertFalse((bool) $ann->fresh()->is_admin);
    }

    public function test_the_version_comes_from_config_then_git(): void
    {
        $repo = sys_get_temp_dir().'/foundation-git-'.uniqid();
        mkdir($repo.'/.git/refs/heads', 0777, true);
        file_put_contents($repo.'/.git/HEAD', "ref: refs/heads/dev\n");
        file_put_contents($repo.'/.git/refs/heads/dev', "3f2a91cdeadbeef0000000000000000000000000\n");
        $this->assertSame(['commit' => '3f2a91c', 'branch' => 'dev'], AppVersion::fromGit($repo));

        // Packed refs, and a worktree whose .git is a file pointing at its own git dir.
        unlink($repo.'/.git/refs/heads/dev');
        file_put_contents($repo.'/.git/packed-refs', "# pack-refs\nabcdef1234567890abcdef1234567890abcdef12 refs/heads/dev\n");
        mkdir($repo.'/.git/worktrees/wt', 0777, true);
        file_put_contents($repo.'/.git/worktrees/wt/HEAD', "ref: refs/heads/dev\n");
        file_put_contents($repo.'/.git/worktrees/wt/commondir', "../..\n");
        mkdir($repo.'/wt');
        file_put_contents($repo.'/wt/.git', 'gitdir: '.$repo.'/.git/worktrees/wt');
        $this->assertSame(['commit' => 'abcdef1', 'branch' => 'dev'], AppVersion::fromGit($repo.'/wt'));
        $this->assertNull(AppVersion::fromGit(sys_get_temp_dir().'/no-such-'.uniqid()));

        config(['foundation.version.app' => 'v2.3.0']);
        AppVersion::flush();
        $html = Blade::render('<x-foundation::version name="Haven" class="text-stone-400" />');
        $this->assertStringContainsString('Haven v2.3.0', $html);
        $this->assertStringContainsString('foundation ', $html);
        $this->assertStringContainsString('text-stone-400', $html);
        $this->assertStringNotContainsString('foundation ', Blade::render('<x-foundation::version :foundation="false" />'));
    }

    public function test_a_docker_build_can_write_the_version_it_found_in_git(): void
    {
        $dir = sys_get_temp_dir().'/foundation-version-'.uniqid();
        mkdir($dir);

        $this->assertSame('', AppVersion::fromFile($dir.'/.version'), 'no file');

        file_put_contents($dir.'/.version', "v1.4.0-3-g3f2a91c\n");
        $this->assertSame('v1.4.0-3-g3f2a91c', AppVersion::fromFile($dir.'/.version'));

        file_put_contents($dir.'/.version', '');
        $this->assertSame('', AppVersion::fromFile($dir.'/.version'), 'a build without history writes nothing');

        file_put_contents($dir.'/.version', str_repeat('x', 200));
        $this->assertSame('', AppVersion::fromFile($dir.'/.version'), 'never a stray file\'s contents');
    }

    public function test_an_image_built_without_a_version_still_shows_when_it_was_built(): void
    {
        $app = sys_get_temp_dir().'/foundation-built-'.uniqid();
        mkdir($app.'/public/build', 0777, true);
        $this->assertNull(AppVersion::builtAt($app), 'nothing built yet');

        file_put_contents($app.'/public/build/manifest.json', '{}');
        touch($app.'/public/build/manifest.json', gmmktime(17, 20, 0, 12, 4, 2026));
        $this->assertSame('Dec 4 17:20', AppVersion::builtAt($app));
    }
}
