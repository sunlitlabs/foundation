<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Gate;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Admin\CannotChangeAdmin;
use Sunlit\Foundation\Mcp\McpOAuth;

class AdminRolesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('foundation.admin.roles.enabled', true);
        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();
        (require __DIR__.'/../database/admin-roles/2026_12_07_000001_create_foundation_admin_roles_tables.php')->up();
        (require __DIR__.'/../database/admin-roles/2026_12_15_000001_add_removed_to_foundation_admin_roles.php')->up();
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
        $router->get('/tickets', fn () => 'tickets')->middleware(['web', 'auth', 'ability:tickets.view'])->name('tickets');
    }

    private function roles(): AdminRoles
    {
        return app(AdminRoles::class);
    }

    private function user(string $name, ?string $role = null, bool $systemAdmin = false): User
    {
        $user = $this->makeUser(['name' => $name, 'is_admin' => $systemAdmin]);

        if ($role !== null) {
            $this->roles()->assign($user, $role);
        }

        return $user;
    }

    public function test_an_admin_can_add_a_person_even_when_registration_is_closed(): void
    {
        $this->app['router']->get('/reset-password/{token}', fn () => 'reset')->name('password.reset');
        $this->app['router']->getRoutes()->refreshNameLookups();
        config()->set('foundation.registration.mode', 'closed');
        \Illuminate\Support\Facades\Schema::create('password_reset_tokens', function ($t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });

        $admin = $this->user('Ada', 'admin');
        $this->actingAs($admin)->get('/admin/system/users')->assertOk()->assertSee('Add a person');

        $this->actingAs($admin)->post('/admin/system/users', ['name' => 'New Person', 'email' => 'New@Example.test'])
            ->assertRedirect()
            ->assertSessionHas('added_link');

        $made = User::query()->where('email', 'new@example.test')->first();
        $this->assertNotNull($made);
        $this->assertSame('New Person', $made->name);

        $this->actingAs($admin)->post('/admin/system/users', ['name' => 'Again', 'email' => 'new@example.test'])
            ->assertSessionHasErrors('email');
    }

    public function test_an_admin_can_delete_an_account_but_not_their_own_or_a_system_admins(): void
    {
        $admin = $this->user('Ada', 'admin');
        $member = $this->user('Mo');
        $boss = $this->user('Boss', null, true);

        $this->actingAs($admin)->delete('/admin/system/users/'.$member->getKey())->assertSessionHas('status');
        $this->assertNull(User::query()->find($member->getKey()));

        $this->actingAs($admin)->delete('/admin/system/users/'.$admin->getKey())->assertSessionHasErrors('users');
        $this->actingAs($admin)->delete('/admin/system/users/'.$boss->getKey())->assertSessionHasErrors('users');
        $this->assertNotNull(User::query()->find($boss->getKey()));
    }

    public function test_support_cannot_add_people(): void
    {
        $support = $this->user('Sam', 'support');

        $this->actingAs($support)->post('/admin/system/users', ['name' => 'X', 'email' => 'x@example.test'])->assertNotFound();
        $this->assertNull(User::query()->where('email', 'x@example.test')->first());
    }

    public function test_the_default_levels_hold_everything_beneath_them(): void
    {
        $roles = $this->roles();

        $this->assertEqualsCanonicalizing(['admin', 'support'], array_keys($roles->descendants('system_admin')));
        $this->assertSame(['support'], array_keys($roles->descendants('admin')));
        $this->assertSame([], $roles->descendants('support'));

        $this->assertContains('*', $roles->effectiveAbilities('system_admin'));
        $this->assertContains('people.view', $roles->effectiveAbilities('admin'));
        $this->assertNotContains('roles.manage', $roles->effectiveAbilities('admin'));
        $this->assertNotContains('mcp.use', $roles->effectiveAbilities('admin'));
    }

    public function test_what_a_role_may_do_comes_from_its_abilities_and_everything_beneath_it(): void
    {
        $roles = $this->roles();
        $roles->ability('tickets.view', 'See tickets', 'Tickets');
        $roles->ability('tickets.reply', 'Reply to tickets', 'Tickets');
        $roles->define('support', 'Support', ['tickets.*'], 'admin');

        $support = $this->user('Sue', 'support');
        $admin = $this->user('Al', 'admin');
        $boss = $this->user('Bo', systemAdmin: true);
        $nobody = $this->user('Nan');

        $this->assertTrue($roles->can($support, 'tickets.reply'));
        $this->assertTrue($roles->can($admin, 'tickets.reply'), 'a role holds what the roles beneath it hold');
        $this->assertFalse($roles->can($support, 'people.view'), 'but not what is above it');
        $this->assertTrue($roles->can($boss, 'anything.at.all'));
        $this->assertFalse($roles->can($nobody, 'panel'));

        $this->assertTrue(Gate::forUser($support)->allows('admin:tickets.reply'));
        $this->assertFalse(Gate::forUser($support)->allows('admin:system.view'));
    }

    public function test_the_admin_gate_means_the_apps_own_admin_screens_not_support(): void
    {
        $this->assertTrue(Gate::forUser($this->user('Al', 'admin'))->allows('admin'));
        $this->assertTrue(Gate::forUser($this->user('Bo', systemAdmin: true))->allows('admin'));
        $this->assertFalse(Gate::forUser($this->user('Sue', 'support'))->allows('admin'));
        $this->assertFalse(Gate::forUser($this->user('Nan'))->allows('admin'));
    }

    public function test_with_levels_off_a_system_admin_does_everything_and_nobody_else_anything(): void
    {
        config(['foundation.admin.roles.enabled' => false]);
        $this->roles()->flush();

        $this->assertFalse($this->roles()->enabled());
        $this->assertTrue($this->roles()->can($this->user('Bo', systemAdmin: true), 'tickets.reply'));
        $this->assertFalse($this->roles()->can($this->user('Nan'), 'panel'));
        $this->assertSame([], $this->roles()->manageable($this->user('Al', systemAdmin: true)));
    }

    public function test_a_role_is_looked_up_per_request_so_a_change_is_seen_at_once(): void
    {
        $user = $this->user('Sue');
        $this->assertFalse($this->roles()->can($user, 'panel'));

        $this->roles()->assign($user, 'support');

        $this->assertTrue($this->roles()->can($user, 'panel'));
    }

    public function test_support_sees_only_its_own_part_of_the_admin_area(): void
    {
        $support = $this->user('Sue', 'support');
        app(Admins::class)->link('Site settings', 'tickets', 'For admins.');
        app(Admins::class)->link('Tickets', 'tickets', 'Waiting for an answer.', 'panel');

        $this->actingAs($support)->get('/admin/system')
            ->assertOk()
            ->assertSee('Tickets')
            ->assertDontSee('Site settings')
            ->assertDontSee('Health checks')
            ->assertSee('You are signed in as Support.');

        $this->actingAs($support)->get('/admin/system/users')->assertNotFound();
        $this->actingAs($support)->get('/admin/system/checks')->assertNotFound();
        $this->actingAs($support)->get('/admin/system/roles')->assertNotFound();
        $this->actingAs($support)->get('/admin/system/setup')->assertNotFound();
        $this->actingAs($this->user('Nan'))->get('/admin/system')->assertNotFound();
    }

    public function test_the_ability_middleware_lets_through_only_roles_that_hold_it(): void
    {
        $this->roles()->ability('tickets.view', 'See tickets', 'Tickets');
        $this->roles()->define('support', 'Support', ['tickets.view'], 'admin');

        $this->get('/tickets')->assertRedirect('/login');
        $this->actingAs($this->user('Sue', 'support'))->get('/tickets')->assertOk();
        $this->actingAs($this->user('Al', 'admin'))->get('/tickets')->assertOk();
        $this->actingAs($this->user('Nan'))->get('/tickets')->assertNotFound();
    }

    public function test_an_admin_manages_the_roles_beneath_theirs_and_no_others(): void
    {
        $admin = $this->user('Al', 'admin');
        $sue = $this->user('Sue');
        $bob = $this->user('Bob');

        $this->assertSame(['support'], array_keys($this->roles()->manageable($admin)));

        $this->actingAs($admin)->post("/admin/system/users/{$sue->id}/roles", ['roles' => ['support', 'admin', 'system_admin']])->assertSessionHas('status');

        $this->assertSame(['support'], $this->roles()->assignedTo($sue), 'only what Admin may manage is saved');

        $this->actingAs($admin)->post("/admin/system/users/{$sue->id}/roles", ['roles' => []]);
        $this->assertSame([], $this->roles()->assignedTo($sue));

        $this->expectException(CannotChangeAdmin::class);
        $this->roles()->assign($bob, 'admin', $admin);
    }

    public function test_changing_your_own_roles_or_giving_system_admin_through_roles_is_refused(): void
    {
        $admin = $this->user('Al', 'admin');
        $other = $this->user('Bob');

        try {
            $this->roles()->assign($admin, 'support', $admin);
            $this->fail('You cannot change your own roles.');
        } catch (CannotChangeAdmin) {
            $this->assertTrue(true);
        }

        $this->expectException(CannotChangeAdmin::class);
        $this->roles()->assign($other, 'system_admin', $this->user('Bo', systemAdmin: true));
    }

    public function test_only_a_system_admin_makes_or_removes_another_system_admin(): void
    {
        $admin = $this->user('Al', 'admin');
        $bob = $this->user('Bob');

        $this->actingAs($admin)->post("/admin/system/users/{$bob->id}/admin")->assertNotFound();
        $this->assertFalse((bool) $bob->fresh()->is_admin);

        $boss = $this->user('Bo', systemAdmin: true);
        $this->actingAs($boss)->post("/admin/system/users/{$bob->id}/admin")->assertSessionHas('status');
        $this->assertTrue((bool) $bob->fresh()->is_admin);
    }

    public function test_the_people_page_lists_roles_and_offers_only_what_you_may_give(): void
    {
        $admin = $this->user('Al', 'admin');
        $this->user('Sue', 'support');

        $this->actingAs($admin)->get('/admin/system/users')
            ->assertOk()
            ->assertSee('People')
            ->assertSee('Support')
            ->assertSee('Save roles')
            ->assertDontSee('Make System Admin');

        $this->actingAs($this->user('Bo', systemAdmin: true))->get('/admin/system/users')->assertOk()->assertSee('Make System Admin');
    }

    public function test_the_roles_page_is_for_system_admins_and_makes_custom_roles(): void
    {
        $this->roles()->ability('tickets.view', 'See tickets', 'Tickets');
        $boss = $this->user('Bo', systemAdmin: true);

        $this->actingAs($this->user('Al', 'admin'))->get('/admin/system/roles')->assertNotFound();

        $this->actingAs($boss)->get('/admin/system/roles')->assertOk()->assertSee('System Admin')->assertSee('Support')->assertSee('Add a role');

        $this->actingAs($boss)->post('/admin/system/roles', [
            'label' => 'Technical support manager',
            'reports_to' => 'admin',
            'abilities' => ['tickets.view', 'not.a.real.ability', '*'],
        ])->assertSessionHas('status');

        $role = $this->roles()->get('technical_support_manager');
        $this->assertNotNull($role);
        $this->assertTrue($role->custom);
        $this->assertSame(['tickets.view'], $role->abilities, 'unknown abilities and "*" are dropped');
        $this->assertSame('admin', $role->reportsTo);

        // It sits under Admin, so Admin holds what it grants and may give it away.
        $this->assertTrue($this->roles()->can($this->user('Al2', 'admin'), 'tickets.view'));
        $this->assertArrayHasKey('technical_support_manager', $this->roles()->manageable($this->user('Al3', 'admin')), 'beneath Admin means Admin manages it');
    }

    public function test_a_custom_role_can_have_its_own_branch_and_never_loops_or_vanishes_while_in_use(): void
    {
        $boss = $this->user('Bo', systemAdmin: true);
        $roles = $this->roles();

        $manager = $roles->saveCustom(['label' => 'Technical support manager', 'reports_to' => 'admin', 'abilities' => []]);
        $level3 = $roles->saveCustom(['label' => 'Level 3', 'reports_to' => $manager->key, 'abilities' => []]);

        $this->assertEqualsCanonicalizing(['support', 'technical_support_manager', 'level_3'], array_keys($roles->descendants('admin')));

        try {
            $roles->saveCustom(['label' => 'Technical support manager', 'reports_to' => $level3->key, 'abilities' => []], $manager->key);
            $this->fail('A role must not report to one beneath it.');
        } catch (CannotChangeAdmin) {
            $this->assertTrue(true);
        }

        $roles->assign($this->makeUser(), $level3->key);

        $this->actingAs($boss)->delete("/admin/system/roles/{$manager->key}")->assertSessionHasErrors('roles');
        $this->actingAs($boss)->delete("/admin/system/roles/{$level3->key}")->assertSessionHasErrors('roles');
        $this->assertNotNull($roles->get($level3->key));
    }

    public function test_roles_an_app_defines_in_code_replace_the_defaults(): void
    {
        $roles = $this->roles();
        $roles->define('support', 'Helpdesk', ['panel'], 'admin');
        $roles->forget('admin');

        $this->assertSame('Helpdesk', $roles->get('support')->label);
        $this->assertNull($roles->get('admin'));
    }

    public function test_mcp_follows_the_system_admin_and_whoever_is_given_it(): void
    {
        $roles = $this->roles();
        // A branch of its own: beneath Admin it would also be held by Admin.
        $roles->define('analyst', 'Analyst', ['mcp.use']);

        $this->assertTrue(McpOAuth::allows($this->user('Bo', systemAdmin: true)));
        $this->assertFalse(McpOAuth::allows($this->user('Al', 'admin')), 'Admin does not get MCP by default');
        $this->assertFalse(McpOAuth::allows($this->user('Sue', 'support')));
        $this->assertTrue(McpOAuth::allows($this->user('An', 'analyst')));

        config(['foundation.mcp.access' => 'users']);
        $this->assertTrue(McpOAuth::allows($this->user('Nan')));
    }

    public function test_the_default_roles_can_be_edited_reset_removed_and_brought_back(): void
    {
        $boss = $this->user('Bo', systemAdmin: true);

        $this->actingAs($boss)->put('/admin/system/roles/support', [
            'label' => 'Helpers',
            'description' => 'Answer people.',
            'reports_to' => 'admin',
            'abilities' => ['tickets.view'],
        ])->assertSessionHas('status');

        $support = $this->roles()->get('support');
        $this->assertSame('Helpers', $support->label);
        $this->assertSame(['tickets.view'], $support->abilities);
        $this->assertTrue($support->overridden);
        $this->assertFalse($support->custom);
        $this->assertTrue($this->roles()->can($this->user('Sue', 'support'), 'tickets.view'));
        $this->assertFalse($this->roles()->can($this->user('Sue2', 'support'), 'tickets.reply'), 'the edit took abilities away');

        $this->actingAs($boss)->get('/admin/system/roles')->assertOk()->assertSee('Helpers')->assertSee('Edited')->assertSee('Put back how it came');

        $this->actingAs($boss)->post('/admin/system/roles/support/reset')->assertSessionHas('status');
        $this->assertSame('Support', $this->roles()->get('support')->label);
        $this->assertFalse($this->roles()->get('support')->overridden);
        $this->assertTrue($this->roles()->can($this->user('Sue3', 'support'), 'tickets.reply'));

        // Removing one needs nobody to hold it; Restore brings it back.
        $this->user('Holder', 'support');
        $this->actingAs($boss)->delete('/admin/system/roles/support')->assertSessionHasErrors('roles');
        \Sunlit\Foundation\Admin\Models\RoleAssignment::query()->where('role', 'support')->delete();
        $this->actingAs($boss)->delete('/admin/system/roles/support')->assertSessionHas('status');
        $this->assertNull($this->roles()->get('support'));
        $this->actingAs($boss)->get('/admin/system/roles')->assertOk()->assertSee('Removed roles')->assertSee('Bring back');

        $this->actingAs($boss)->post('/admin/system/roles/support/reset')->assertSessionHas('status');
        $this->assertSame('Support', $this->roles()->get('support')->label);
    }

    public function test_system_admin_can_be_renamed_but_keeps_everything_and_stays_on_top(): void
    {
        $boss = $this->user('Bo', systemAdmin: true);

        $this->actingAs($boss)->put('/admin/system/roles/system_admin', [
            'label' => 'Owner',
            'reports_to' => 'admin',
            'abilities' => [],
        ])->assertSessionHas('status');

        $owner = $this->roles()->get('system_admin');
        $this->assertSame('Owner', $owner->label);
        $this->assertSame(['*'], $owner->abilities);
        $this->assertNull($owner->reportsTo);
        $this->assertTrue($this->roles()->can($boss, 'roles.manage'));

        $this->actingAs($boss)->delete('/admin/system/roles/system_admin')->assertSessionHasErrors('roles');
        $this->assertNotNull($this->roles()->get('system_admin'));
    }

    public function test_the_admin_menu_shows_each_person_only_what_their_roles_allow(): void
    {
        $this->app['router']->get('/shop/stock', fn () => 'stock')->middleware('web')->name('shop.stock');
        $this->app['router']->getRoutes()->refreshNameLookups();
        app(Admins::class)->link('Stock', 'shop.stock', 'What is on the shelf.', 'admin');

        $menu = fn ($user) => collect(app(\Sunlit\Foundation\Admin\AdminMenu::class)->sections($user))->flatMap(fn ($s) => collect($s['items'])->pluck('label'))->all();

        $boss = $menu($this->user('Bo', systemAdmin: true));
        $this->assertContains('Roles', $boss);
        $this->assertContains('Stock', $boss);

        $support = $menu($this->user('Sue', 'support'));
        $this->assertContains('Overview', $support);
        $this->assertNotContains('Roles', $support);
        $this->assertNotContains('Stock', $support);

        $page = $this->actingAs($this->user('Bo2', systemAdmin: true))->get('/admin/system')->assertOk();
        $page->assertSee('data-admin-shell', false)->assertSee('data-admin-menu', false)->assertSee('Back to');
    }
}
