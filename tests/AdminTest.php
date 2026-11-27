<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Sunlit\Foundation\Admin\Admins;

class AdminTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->get('/admin', fn () => 'admin area')->middleware('admin');
    }

    public function test_the_admin_column_decides_by_default(): void
    {
        $admin = $this->makeUser(['is_admin' => true]);
        $user = $this->makeUser();

        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($user->isAdmin());
        $this->assertTrue(Gate::forUser($admin)->allows('admin'));
        $this->assertFalse(Gate::forUser($user)->allows('admin'));
        $this->assertFalse(app(Admins::class)->check(null));
    }

    public function test_a_custom_resolver_replaces_the_column(): void
    {
        app(Admins::class)->resolveUsing(fn ($user) => $user->role === 'admin');

        $this->assertTrue($this->makeUser(['role' => 'admin'])->isAdmin());
        $this->assertFalse($this->makeUser(['is_admin' => true])->isAdmin());
    }

    public function test_the_column_is_configurable(): void
    {
        config(['foundation.admin.column' => 'role']);

        $this->assertTrue($this->makeUser(['role' => 'yes'])->isAdmin());
    }

    public function test_the_middleware_hides_the_admin_area_from_everyone_else(): void
    {
        $this->get('/admin')->assertNotFound();
        $this->actingAs($this->makeUser())->get('/admin')->assertNotFound();
        $this->actingAs($this->makeUser(['is_admin' => true]))->get('/admin')->assertOk()->assertSee('admin area');
    }

    public function test_the_deny_status_is_configurable(): void
    {
        config(['foundation.admin.deny_status' => 403]);

        $this->actingAs($this->makeUser())->get('/admin')->assertForbidden();
    }

    public function test_the_last_admin_is_detected(): void
    {
        $first = $this->makeUser(['is_admin' => true]);

        $this->assertTrue(app(Admins::class)->isLast($first, User::class));

        $this->makeUser(['is_admin' => true]);

        $this->assertFalse(app(Admins::class)->isLast($first, User::class));
        $this->assertFalse(app(Admins::class)->isLast($this->makeUser(), User::class));
    }
}
