<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Cache;
use Sunlit\Foundation\Setup\SetupState;

class SetupTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->middleware('foundation.setup')->group(function ($router) {
            $router->get('/', fn () => 'home');
            $router->get('/setup', fn () => 'setup wizard');
            $router->get('/up', fn () => 'healthy');
        });
    }

    public function test_every_page_goes_to_setup_until_an_admin_exists(): void
    {
        $this->get('/')->assertRedirect('/setup');
        $this->get('/setup')->assertOk()->assertSee('setup wizard');
        $this->get('/up')->assertOk();

        $this->makeUser(['is_admin' => true]);

        $this->get('/')->assertOk()->assertSee('home');
        $this->get('/setup')->assertOk();
    }

    public function test_a_plain_user_does_not_complete_setup(): void
    {
        $this->makeUser();

        $this->get('/')->assertRedirect('/setup');
    }

    public function test_the_incomplete_state_is_never_cached(): void
    {
        $this->assertFalse(app(SetupState::class)->isComplete());
        $this->assertNull(Cache::get('foundation.setup.complete'));

        $this->makeUser(['is_admin' => true]);

        $this->assertTrue(app(SetupState::class)->isComplete());
        $this->assertTrue(Cache::get('foundation.setup.complete'));
    }

    public function test_complete_is_remembered_even_if_the_admin_goes_away(): void
    {
        $this->makeUser(['is_admin' => true]);
        $this->assertTrue(app(SetupState::class)->isComplete());

        User::query()->delete();

        $this->assertTrue(app(SetupState::class)->isComplete());
        $this->get('/')->assertOk();

        app(SetupState::class)->reset();
        $this->assertFalse(app(SetupState::class)->isComplete());
    }

    public function test_setup_can_close_once_complete(): void
    {
        config(['foundation.setup.close_when_complete' => true]);
        $this->makeUser(['is_admin' => true]);

        $this->get('/setup')->assertNotFound();
    }

    public function test_a_custom_rule_decides_completion(): void
    {
        app(SetupState::class)->completeUsing(fn () => User::query()->exists());

        $this->get('/')->assertRedirect('/setup');
        $this->makeUser();
        $this->get('/')->assertOk();
    }

    public function test_tracking_depends_on_the_admin_column_or_a_rule(): void
    {
        $this->assertTrue(app(SetupState::class)->isTracked());

        config(['foundation.admin.column' => 'missing_column']);
        $this->assertFalse(app(SetupState::class)->isTracked());

        app(SetupState::class)->completeUsing(fn () => true);
        $this->assertTrue(app(SetupState::class)->isTracked());
    }
}
