<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Sunlit\Foundation\FoundationServiceProvider;
use Sunlit\Foundation\Http\Middleware\EnsureAdmin;

class AppOverridesTest extends TestCase
{
    public function test_an_app_alias_and_gate_of_the_same_name_are_kept(): void
    {
        $router = $this->app['router'];
        $router->aliasMiddleware('admin', AppOwnAdmin::class);
        Gate::define('admin', fn () => true);

        (new FoundationServiceProvider($this->app))->boot($router);

        $this->assertSame(AppOwnAdmin::class, $router->getMiddleware()['admin']);
        $this->assertTrue(Gate::forUser($this->makeUser())->allows('admin'));
    }

    public function test_the_package_alias_is_registered_when_the_app_has_none(): void
    {
        $this->assertSame(EnsureAdmin::class, $this->app['router']->getMiddleware()['admin']);
    }
}

class AppOwnAdmin {}
