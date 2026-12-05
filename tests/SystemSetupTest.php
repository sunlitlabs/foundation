<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Sunlit\Foundation\Settings\SystemSetup;

class SystemSetupTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('foundation.sms.routes', true);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('foundation.sms.switchboard.url', 'https://env.example.test');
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
    }

    public function test_the_system_checks_come_as_json_so_the_page_does_not_wait_for_them(): void
    {
        $admin = $this->makeUser(['is_admin' => true]);

        $this->actingAs($admin)->get('/admin/system')->assertOk()->assertSee('Checking…')->assertDontSee('Application key', false);

        $checks = $this->actingAs($admin)->getJson('/admin/system/checks')->assertOk()->json();
        $this->assertContains('Application key', array_column($checks['checks'], 'name'));
        $this->assertArrayHasKey('failing', $checks);
        $this->actingAs($this->makeUser())->getJson('/admin/system/checks')->assertNotFound();
    }

    public function test_keys_saved_on_the_setup_page_win_over_the_environment_and_secrets_are_not_shown_again(): void
    {
        $admin = $this->makeUser(['is_admin' => true]);

        $this->actingAs($admin)->get('/admin/system/setup')->assertOk()->assertSee('Switchboard')->assertSee('From the environment');
        $this->actingAs($this->makeUser())->get('/admin/system/setup')->assertNotFound();

        $this->actingAs($admin)->post('/admin/system/setup/switchboard', [
            'url' => 'https://board.example.test',
            'token' => 'secret-token-123',
            'callback_secret' => 'hook-secret-456',
        ])->assertRedirect();

        $stored = DB::table('settings')->where('key', 'setup.switchboard.token')->value('value');
        $this->assertStringNotContainsString('secret-token-123', (string) $stored, 'encrypted at rest');

        SystemSetup::apply();
        $this->assertSame('https://board.example.test', config('foundation.sms.switchboard.url'));
        $this->assertSame('secret-token-123', config('foundation.sms.switchboard.token'));
        $this->assertSame('hook-secret-456', config('foundation.sms.switchboard.callback_secret'));

        $this->actingAs($admin)->get('/admin/system/setup')->assertOk()->assertSee('Saved here')->assertDontSee('secret-token-123');

        // A blank secret keeps what is saved; a blank plain field goes back to the environment.
        $this->actingAs($admin)->post('/admin/system/setup/switchboard', ['url' => '', 'token' => '', 'callback_secret' => ''])->assertRedirect();
        SystemSetup::apply();
        $this->assertSame('secret-token-123', config('foundation.sms.switchboard.token'));
        $this->assertSame('https://env.example.test', config('foundation.sms.switchboard.url'));

        $this->actingAs($admin)->delete('/admin/system/setup/switchboard')->assertRedirect();
        $this->assertSame(0, DB::table('settings')->where('key', 'like', 'setup.switchboard.%')->count());
    }

    public function test_the_setup_page_rejects_a_bad_address_and_an_unknown_group(): void
    {
        $admin = $this->makeUser(['is_admin' => true]);

        $this->actingAs($admin)->post('/admin/system/setup/switchboard', ['url' => 'not a url'])->assertSessionHasErrors('url');
        $this->actingAs($admin)->post('/admin/system/setup/nope', [])->assertNotFound();
    }
}
