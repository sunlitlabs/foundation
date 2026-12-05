<?php

namespace Sunlit\Foundation\Tests;

use Sunlit\Foundation\Sms\ConsentSource;
use Sunlit\Foundation\Sms\Sms;
use Sunlit\Foundation\Sms\SmsConsent;
use Sunlit\Foundation\Sms\SmsManager;

class SmsAdminTest extends TestCase
{
    private const PHONE = '+15555550123';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('app.name', 'Testapp');
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('foundation.sms.routes', true);
        $app['config']->set('foundation.sms.log.inbound_secret', 'shh');
        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();
        (require __DIR__.'/../stubs/migrations/create_sms_consents_table.php.stub')->up();
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
    }

    private function sms(): Sms
    {
        return $this->app->make(Sms::class);
    }

    private function admin(): User
    {
        return $this->makeUser(['name' => 'Ann Admin', 'is_admin' => true]);
    }

    /** @return list<array{to: string, body: string}> */
    private function sent(): array
    {
        return $this->app->make(SmsManager::class)->provider()->sent;
    }

    private function reply(string $body, string $from = '(555) 555-0123'): ?string
    {
        return $this->post('/sms/inbound', ['From' => $from, 'Body' => $body], ['X-Sms-Secret' => 'shh'])->assertOk()->json('reply');
    }

    private function agreed(): SmsConsent
    {
        $consent = $this->sms()->requestConsent(self::PHONE, ConsentSource::Invited);
        $this->sms()->confirm($consent, 'sms', sendWelcome: false);

        return $consent->fresh();
    }

    public function test_only_system_admins_reach_the_page_and_it_is_linked_from_the_system_page(): void
    {
        $this->get('/admin/system/texting')->assertRedirect('/login');
        $this->actingAs($this->makeUser())->get('/admin/system/texting')->assertNotFound();

        $this->actingAs($this->admin())->get('/admin/system')->assertOk()->assertSee('Texting')->assertSee(url('/admin/system/texting'), false);
        $this->actingAs($this->admin())->get('/admin/system/texting')
            ->assertOk()
            ->assertSee('Texts are sent through')
            ->assertSee('Nothing has arrived yet');

        // The connection check is asked for after the page loads, so a slow text service never holds the page.
        $this->actingAs($this->admin())->getJson('/admin/system/texting/connection')->assertOk()->assertJsonPath('status', 'ok')->assertJsonFragment(['message' => 'the log driver: texts are written to the log, not sent']);
    }

    public function test_it_asks_a_number_to_agree_and_refuses_to_text_one_that_has_not(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/system/texting/ask', ['phone' => 'nope'])->assertSessionHasErrors('phone');
        $this->assertSame([], $this->sent());

        $this->actingAs($admin)->post('/admin/system/texting/send', ['phone' => self::PHONE])
            ->assertRedirect()
            ->assertSessionHas('texting_error');
        $this->assertSame([], $this->sent(), 'the consent rules cannot be skipped from here');

        $this->actingAs($admin)->post('/admin/system/texting/ask', ['phone' => '(555) 555-0123'])->assertRedirect()->assertSessionHas('status');
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('Ann Admin added this number', $this->sent()[0]['body']);
        $this->assertTrue(SmsConsent::forPhone(self::PHONE)->isPending());

        $this->actingAs($admin)->get('/admin/system/texting?phone='.urlencode(self::PHONE))->assertSee('Waiting for YES');
    }

    public function test_a_test_text_goes_out_and_the_reply_is_noticed_and_reported(): void
    {
        $admin = $this->admin();
        $this->agreed();

        $this->actingAs($admin)->get('/admin/system/texting?phone='.urlencode(self::PHONE))->assertSee('Agreed')->assertSee('Send a test text');
        $this->actingAs($admin)->post('/admin/system/texting/send', ['phone' => self::PHONE])->assertSessionHas('status');

        $body = collect($this->sent())->last()['body'];
        $this->assertStringContainsString('Test text', $body);
        $this->assertStringContainsString('Reply TEST', $body);

        $this->actingAs($admin)->getJson('/admin/system/texting/status?phone='.urlencode(self::PHONE))
            ->assertOk()->assertJson(['consent' => 'confirmed', 'test' => ['replied_at' => null]]);

        $this->assertStringContainsString('Got your TEST reply', (string) $this->reply('test'));

        $status = $this->actingAs($admin)->getJson('/admin/system/texting/status?phone='.urlencode(self::PHONE))->json();
        $this->assertNotNull($status['test']['replied_at']);
        $this->actingAs($admin)->get('/admin/system/texting')->assertSee('a reply')->assertDontSee('Nothing has arrived yet');
    }

    public function test_a_test_reply_from_a_number_nobody_tested_is_left_alone_and_a_stopped_number_is_told_the_way_back(): void
    {
        $admin = $this->admin();
        $this->agreed();

        $this->assertNull($this->reply('TEST'), 'nobody started a test, so it is nobody\'s answer');
        $this->assertFalse($this->sms()->wasClaimed());

        $this->reply('STOP');
        $this->actingAs($admin)->get('/admin/system/texting?phone='.urlencode(self::PHONE))->assertSee('Replied STOP')->assertSee('text START to the number');

        $before = count($this->sent());
        $this->actingAs($admin)->post('/admin/system/texting/ask', ['phone' => self::PHONE])->assertSessionHas('status');
        $this->assertCount($before, $this->sent(), 'no new request to a number that texted STOP');
    }
}
