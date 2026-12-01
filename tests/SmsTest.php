<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Sunlit\Foundation\Sms\ConsentSource;
use Sunlit\Foundation\Sms\ConsentStatus;
use Sunlit\Foundation\Sms\Events\SmsConsentChanged;
use Sunlit\Foundation\Sms\PhoneNumber;
use Sunlit\Foundation\Sms\Providers\LogProvider;
use Sunlit\Foundation\Sms\Providers\TwilioProvider;
use Sunlit\Foundation\Sms\Sms;
use Sunlit\Foundation\Sms\SmsConsent;
use Sunlit\Foundation\Sms\SmsManager;

class SmsTest extends TestCase
{
    private const PHONE = '+15555550123';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('app.name', 'Testapp');
        $app['config']->set('foundation.sms.routes', true);
        $app['config']->set('foundation.legal.routes', true);
        $app['config']->set('foundation.sms.log.inbound_secret', 'shh');
        $app['config']->set('foundation.legal.company', 'Example Co');
        $app['config']->set('foundation.legal.contact_email', 'privacy@example.test');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();
        (require __DIR__.'/../stubs/migrations/create_sms_consents_table.php.stub')->up();
    }

    private function sms(): Sms
    {
        return $this->app->make(Sms::class);
    }

    /** @return list<array{to: string, body: string}> */
    private function sent(): array
    {
        $provider = $this->app->make(SmsManager::class)->provider();
        $this->assertInstanceOf(LogProvider::class, $provider);

        return $provider->sent;
    }

    private function reply(string $body, string $from = '(555) 555-0123'): string
    {
        return (string) $this->post('/sms/inbound', ['From' => $from, 'Body' => $body], ['X-Sms-Secret' => 'shh'])
            ->assertOk()->json('reply');
    }

    public function test_receives_texts_finds_the_consent_for_the_users_phone(): void
    {
        (require __DIR__.'/../stubs/migrations/add_phone_to_users_table.php.stub')->up();
        $user = TextableUser::query()->create(['name' => 'Bo', 'email' => 'bo@example.test', 'password' => 'x', 'phone' => '(555) 555-0123']);

        $this->assertNull($user->smsConsent());
        $this->assertFalse($user->wantsText());

        $this->sms()->requestConsent($user->phone, ConsentSource::Profile, owner: $user);
        $this->assertTrue($user->smsConsent()->isPending());

        $this->reply('YES');
        $this->assertTrue($user->wantsText());
        $this->assertSame('(555) 555-0123', $user->routeNotificationForSms());
        $this->assertNull((new TextableUser)->smsConsent());
    }

    public function test_phone_numbers_are_normalised(): void
    {
        $this->assertSame(self::PHONE, PhoneNumber::normalize('(555) 555-0123'));
        $this->assertSame(self::PHONE, PhoneNumber::normalize('1-555-555-0123'));
        $this->assertSame('+442071838750', PhoneNumber::normalize('+44 20 7183 8750'));
        $this->assertNull(PhoneNumber::normalize('12345'));
    }

    public function test_a_sign_up_is_asked_to_confirm_and_gets_nothing_else_until_it_replies_yes(): void
    {
        Event::fake([SmsConsentChanged::class]);
        $user = $this->makeUser();

        $consent = $this->sms()->requestConsent('555-555-0123', ConsentSource::Registration, owner: $user);

        $this->assertSame(ConsentStatus::Pending, $consent->status);
        $this->assertTrue($consent->owner->is($user));
        $this->assertStringContainsString('Testapp', $consent->consent_text);
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('Reply YES', $this->sent()[0]['body']);
        $this->assertStringContainsString('/sms/confirm/'.$consent->token, $this->sent()[0]['body']);
        $this->assertFalse($this->sms()->send(self::PHONE, 'Hello'));
        $this->assertCount(1, $this->sent());

        $this->assertStringContainsString('You are signed up', $this->reply('Yes!'));

        $consent->refresh();
        $this->assertTrue($consent->isConfirmed());
        $this->assertSame('sms', $consent->confirmed_via);
        $this->assertSame(['requested', 'confirmed'], array_column($consent->log, 'event'));
        $this->assertTrue($this->sms()->send(self::PHONE, 'Hello'));
        Event::assertDispatchedTimes(SmsConsentChanged::class, 2);
    }

    public function test_stop_wins_and_an_opted_out_number_is_never_invited_again(): void
    {
        $consent = $this->sms()->requestConsent(self::PHONE, ConsentSource::Profile);
        $this->sms()->confirm($consent, 'web');

        $this->assertStringContainsString('unsubscribed', $this->reply('STOP'));
        $this->assertFalse($this->sms()->send(self::PHONE, 'Hello'));

        $before = count($this->sent());
        $again = $this->sms()->requestConsent(self::PHONE, ConsentSource::Invited, inviter: 'Ann');
        $this->assertTrue($again->isOptedOut());
        $this->assertCount($before, $this->sent());

        // Their own START signs them back up.
        $this->assertStringContainsString('You are signed up', $this->reply('START'));
        $this->assertTrue($this->sms()->canText(self::PHONE));
    }

    public function test_someone_added_by_another_person_is_told_who_and_why(): void
    {
        $consent = $this->sms()->requestConsent(self::PHONE, ConsentSource::Invited, inviter: 'Ann');

        $text = $this->sent()[0]['body'];
        $this->assertStringContainsString('Ann added this number', $text);
        $this->assertStringContainsString('Nothing more will be sent unless you agree', $text);
        $this->assertSame($text, $consent->consent_text);
        $this->assertNull($consent->ip);

        // A stray YES from a number nobody asked about only gets help.
        $this->assertStringContainsString('Help:', $this->reply('yes', '+15555550199'));
        $this->assertFalse($this->sms()->canText('+15555550199'));
    }

    public function test_the_link_shows_a_button_and_only_the_button_confirms(): void
    {
        $consent = $this->sms()->requestConsent(self::PHONE, ConsentSource::Registration);

        $this->get('/sms/confirm/'.$consent->token)->assertOk()->assertSee('Yes, send me texts')->assertSee('0123');
        $this->assertTrue($consent->fresh()->isPending());

        $this->post('/sms/confirm/'.$consent->token)->assertOk()->assertSee('signed up');
        $this->assertSame('link', $consent->fresh()->confirmed_via);
        $this->post('/sms/confirm/'.$consent->token)->assertNotFound();
        $this->get('/sms/confirm/nope')->assertOk()->assertSee('expired');
    }

    public function test_the_app_can_answer_replies_from_confirmed_numbers(): void
    {
        $seen = [];
        $this->sms()->onReply(function ($message, $consent) use (&$seen) {
            $seen[] = $message->from;
            $this->assertSame(self::PHONE, $consent->phone);

            return match ($message->keyword()) {
                'YES', 'NO' => 'Shift '.$message->text().' noted.',
                'QUIET' => '',
                default => null,
            };
        });
        $this->sms()->onReply(fn ($message) => $message->keyword() === 'LATER' ? 'Second handler.' : null);

        // A pending number confirms with YES as before; handlers never see it.
        $this->sms()->requestConsent(self::PHONE, ConsentSource::Profile);
        $this->assertStringContainsString('Testapp', $this->reply('YES'));
        $this->assertSame([], $seen);

        // Confirmed: YES now goes to the app, not the "already confirmed" reply.
        $this->assertSame('Shift YES 12 noted.', $this->reply(' YES 12 '));
        $this->assertSame('Shift no noted.', $this->reply('no'));
        $this->assertSame('', $this->reply('quiet'), 'claimed with no reply');
        $this->assertSame('Second handler.', $this->reply('later'));
        $this->assertSame('', $this->reply('hello'), 'unclaimed text gets no reply');

        // STOP always wins, and an opted-out number never reaches handlers.
        $count = count($seen);
        $this->assertNotSame('', $this->reply('STOP'));
        $this->assertTrue(SmsConsent::forPhone(self::PHONE)->isOptedOut());
        $this->reply('YES');
        $this->assertCount($count, $seen);

        // Unknown numbers never reach handlers.
        $this->reply('YES', '+15555550199');
        $this->assertCount($count, $seen);
    }

    public function test_inbound_without_the_secret_is_refused(): void
    {
        $this->post('/sms/inbound', ['From' => self::PHONE, 'Body' => 'YES'])->assertForbidden();
    }

    public function test_twilio_sends_through_the_messaging_service_and_checks_signatures(): void
    {
        config()->set('foundation.sms.driver', 'twilio');
        config()->set('foundation.sms.twilio', ['sid' => 'AC1', 'token' => 'tok', 'messaging_service_sid' => 'MG1', 'from' => null, 'verify_signature' => true]);
        $this->app->forgetInstance(SmsManager::class);
        $this->app->forgetInstance(Sms::class);
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201)]);

        $this->sms()->requestConsent(self::PHONE, ConsentSource::Registration);
        Http::assertSent(fn ($request) => $request['MessagingServiceSid'] === 'MG1' && $request['To'] === self::PHONE);

        $params = ['From' => self::PHONE, 'Body' => 'YES'];
        $url = url('/sms/inbound');
        $this->post('/sms/inbound', $params, ['X-Twilio-Signature' => 'wrong'])->assertForbidden();

        $this->post('/sms/inbound', $params, ['X-Twilio-Signature' => TwilioProvider::signature('tok', $url, $params)])
            ->assertOk()
            ->assertHeader('Content-Type', 'text/xml; charset=utf-8')
            ->assertSee('<Message>Testapp: You are signed up', false);

        // Twilio answers STOP itself, so the app records it without a second reply.
        $stop = ['From' => self::PHONE, 'Body' => 'stop'];
        $this->post('/sms/inbound', $stop, ['X-Twilio-Signature' => TwilioProvider::signature('tok', $url, $stop)])
            ->assertOk()->assertDontSee('<Message>', false);
        $this->assertTrue(SmsConsent::forPhone(self::PHONE)->isOptedOut());
    }

    public function test_the_notification_channel_skips_numbers_that_have_not_agreed(): void
    {
        $notifiable = new class
        {
            use \Illuminate\Notifications\Notifiable;

            public function routeNotificationForSms(): string
            {
                return '+15555550123';
            }
        };
        $notification = new class extends \Illuminate\Notifications\Notification
        {
            public function via(): array
            {
                return [\Sunlit\Foundation\Sms\SmsChannel::class];
            }

            public function toSms(): string
            {
                return 'Pickup tomorrow';
            }
        };

        $notifiable->notify($notification);
        $this->assertSame([], $this->sent());

        $this->sms()->confirm($this->sms()->requestConsent(self::PHONE, ConsentSource::Profile), 'web', sendWelcome: false);
        $notifiable->notify($notification);
        $this->assertSame('Pickup tomorrow', collect($this->sent())->last()['body']);
    }

    public function test_privacy_policy_and_sms_terms_pages(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('Privacy Policy')
            ->assertSee('Example Co')
            ->assertSee('privacy@example.test')
            // Word for word what carriers' A2P 10DLC campaign review looks for.
            ->assertSee('We do not sell or share your SMS opt-in data or personal information with third parties for marketing purposes.')
            ->assertSee('We do not share, sell or rent your mobile phone number');

        $this->get('/sms-terms')->assertOk()
            ->assertSee('Testapp')
            ->assertSee('Reply')
            ->assertSee('Mobile carriers are not liable');
    }
}

class TextableUser extends User
{
    use \Sunlit\Foundation\Sms\Concerns\ReceivesTexts;
}
