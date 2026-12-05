<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Doctor\Result;
use Sunlit\Foundation\Sms\ConsentSource;
use Sunlit\Foundation\Sms\Sms;
use Sunlit\Foundation\Sms\SmsConsent;
use Sunlit\Foundation\Sms\SmsSelfTest;

class SwitchboardSmsTest extends TestCase
{
    private const PHONE = '+15555550123';

    private const SECRET = 'callback-secret';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('app.name', 'Testapp');
        $app['config']->set('foundation.sms.routes', true);
        $app['config']->set('foundation.legal.routes', true);
        $app['config']->set('foundation.sms.driver', 'switchboard');
        $app['config']->set('foundation.sms.switchboard.url', 'https://switchboard.example.test');
        $app['config']->set('foundation.sms.switchboard.token', 'sb_token');
        $app['config']->set('foundation.sms.switchboard.callback_secret', self::SECRET);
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

    private function fakeSwitchboard(): void
    {
        Http::fake([
            'switchboard.example.test/api/v1/messages' => Http::response(['id' => 1, 'status' => 'sent'], 201),
            'switchboard.example.test/api/v1/consent' => Http::response(['status' => 'requested'], 202),
            'switchboard.example.test/api/v1/consent/confirm' => Http::response(['status' => 'agreed'], 200),
            'switchboard.example.test/api/v1/client' => Http::response(['slug' => 'haven', 'program_name' => 'Testapp', 'purpose' => 'x', 'site_url' => 'https://example.test']),
        ]);
    }

    /** @return list<HttpRequest> */
    private function requestsTo(string $path): array
    {
        return Http::recorded()
            ->map(fn (array $pair) => $pair[0])
            ->filter(fn (HttpRequest $request) => str_ends_with(parse_url($request->url(), PHP_URL_PATH), $path))
            ->values()
            ->all();
    }

    private function confirmed(): SmsConsent
    {
        $consent = $this->sms()->requestConsent(self::PHONE, ConsentSource::Profile);
        $this->sms()->confirm($consent, 'sms', sendWelcome: false);
        Http::fake();

        return $consent->fresh();
    }

    /** @param  array<string, mixed>  $payload */
    private function webhook(array $payload, ?string $signature = null)
    {
        $body = json_encode($payload);
        $signature ??= 'sha256='.hash_hmac('sha256', $body, self::SECRET);

        return $this->call('POST', '/sms/inbound', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SWITCHBOARD_SIGNATURE' => $signature], $body);
    }

    public function test_the_opt_in_request_goes_out_in_the_apps_words_with_its_own_pages_as_evidence(): void
    {
        $this->fakeSwitchboard();

        $consent = $this->sms()->requestConsent(self::PHONE, ConsentSource::Profile);

        [$request] = $this->requestsTo('/consent');
        $this->assertSame('Bearer sb_token', $request->header('Authorization')[0]);
        $this->assertSame('sms:'.self::PHONE, $request['to']);
        $this->assertStringContainsString('Testapp', $request['body']);
        $this->assertStringContainsString('/sms/confirm/'.$consent->token, $request['body'], 'the confirmation link is the app\'s own');
        $this->assertStringNotContainsStringIgnoringCase('switchboard', $request['body']);

        $evidence = $request['evidence'];
        $this->assertSame(url('/sms/confirm/'.$consent->token), $evidence['confirm_url']);
        $this->assertSame(url('/sms-terms'), $evidence['terms_url']);
        $this->assertSame(url('/privacy'), $evidence['privacy_url']);
        $this->assertSame('profile', $evidence['source']);
        $this->assertStringContainsString('By checking this box', $evidence['text']);
        $this->assertTrue($consent->isPending());
        $this->assertSame([], $this->requestsTo('/messages'), 'nothing goes out as an ordinary message before they agree');
    }

    public function test_only_numbers_that_agreed_in_the_app_are_texted_and_replies_are_listened_for_when_the_app_answers_them(): void
    {
        $this->fakeSwitchboard();

        $this->assertFalse($this->sms()->send(self::PHONE, 'Hello'), 'the app gates first');
        $this->assertSame([], $this->requestsTo('/messages'));

        $this->confirmed();
        $this->fakeSwitchboard();

        $this->assertTrue($this->sms()->send(self::PHONE, 'Pickup moved.', ['reference' => 'pickup-1']));
        [$plain] = $this->requestsTo('/messages');
        $this->assertSame(['to' => 'sms:'.self::PHONE, 'body' => 'Pickup moved.', 'reference' => 'pickup-1'], $plain->data());

        $this->sms()->onReply(fn () => null);
        $this->sms()->send(self::PHONE, 'Shift open. Reply YES to take it.');
        $this->sms()->send(self::PHONE, 'No replies wanted.', ['listen' => false]);

        [, $offer, $quiet] = $this->requestsTo('/messages');
        $this->assertSame(['type' => 'any', 'expiry' => 'at', 'ttl_seconds' => 172800], $offer['listen']);
        $this->assertArrayNotHasKey('listen', $quiet->data());
    }

    public function test_confirming_on_the_apps_own_page_tells_switchboard_before_the_welcome_goes_out(): void
    {
        $this->fakeSwitchboard();
        $consent = $this->sms()->requestConsent(self::PHONE, ConsentSource::Profile);

        $this->post('/sms/confirm/'.$consent->token)->assertOk();

        $this->assertTrue($consent->fresh()->isConfirmed());
        $this->assertSame('link', $consent->fresh()->confirmed_via);

        $paths = Http::recorded()->map(fn ($pair) => parse_url($pair[0]->url(), PHP_URL_PATH))->values()->all();
        $this->assertSame(['/api/v1/consent', '/api/v1/consent/confirm', '/api/v1/messages'], $paths);
        [$confirm] = $this->requestsTo('/consent/confirm');
        $this->assertSame(['to' => 'sms:'.self::PHONE, 'via' => 'link'], array_intersect_key($confirm->data(), ['to' => 1, 'via' => 1]));
    }

    public function test_replies_must_be_signed_and_the_apps_answer_goes_back_as_a_message(): void
    {
        $this->confirmed();
        $this->fakeSwitchboard();
        $this->sms()->onReply(fn ($message) => $message->keyword() === 'YES' ? 'Shift '.$message->text().' is yours.' : null);

        $payload = ['delivery_id' => 7, 'message' => ['id' => 9, 'channel' => 'sms', 'address' => 'sms:'.self::PHONE, 'body' => 'yes 12']];

        $this->webhook($payload, 'sha256=wrong')->assertForbidden();
        $this->post('/sms/inbound', $payload)->assertForbidden();
        $this->assertSame([], $this->requestsTo('/messages'));

        $this->webhook($payload)->assertOk()->assertJson(['ok' => true]);

        [$reply] = $this->requestsTo('/messages');
        $this->assertSame('sms:'.self::PHONE, $reply['to']);
        $this->assertSame('Shift yes 12 is yours.', $reply['body']);
    }

    public function test_the_texting_test_listens_for_the_word_test_only_and_stops_listening_once_it_is_answered(): void
    {
        $this->confirmed();
        Http::fake(['switchboard.example.test/api/v1/listeners/*' => Http::response('', 204)]);
        $this->fakeSwitchboard();

        $this->sms()->send(self::PHONE, 'Test text', ['listen' => SmsSelfTest::listenSpec(), 'reference' => SmsSelfTest::REFERENCE]);
        SmsSelfTest::begin(self::PHONE);

        [$sent] = $this->requestsTo('/messages');
        $this->assertSame('keyword', $sent['listen']['type']);
        $this->assertSame('TEST', $sent['listen']['keyword']);
        $this->assertSame(3 * 3600, $sent['listen']['ttl_seconds']);
        $this->assertSame(SmsSelfTest::REFERENCE, $sent['reference']);

        // Any capitalisation counts as the same word.
        $payload = ['delivery_id' => 7, 'listener_id' => 41, 'reference' => SmsSelfTest::REFERENCE, 'message' => ['id' => 9, 'channel' => 'sms', 'address' => 'sms:'.self::PHONE, 'body' => 'tEsT!']];
        $this->webhook($payload)->assertOk()->assertJson(['ok' => true, 'claimed' => true]);

        $this->assertNotNull(SmsSelfTest::state(self::PHONE)['replied_at']);
        $ended = collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/listeners/41'));
        $this->assertCount(1, $ended);
    }

    public function test_an_ordinary_reply_never_ends_a_listener(): void
    {
        $this->confirmed();
        $this->fakeSwitchboard();
        $this->sms()->onReply(fn ($message) => 'Thanks');

        $this->webhook(['delivery_id' => 7, 'listener_id' => 41, 'reference' => 'slot-9', 'message' => ['id' => 9, 'channel' => 'sms', 'address' => 'sms:'.self::PHONE, 'body' => 'yes']])
            ->assertOk()->assertJson(['claimed' => true]);

        $deletes = collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => $r->method() === 'DELETE');
        $this->assertCount(0, $deletes);
    }

    public function test_replies_are_refused_when_no_callback_secret_is_set(): void
    {
        config(['foundation.sms.switchboard.callback_secret' => null]);
        $this->app->make(\Sunlit\Foundation\Sms\SmsManager::class)->forgetDrivers();

        $body = json_encode(['message' => ['address' => 'sms:'.self::PHONE, 'body' => 'YES']]);
        $this->call('POST', '/sms/inbound', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SWITCHBOARD_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, '')], $body)->assertForbidden();
    }

    public function test_yes_and_stop_at_the_number_update_the_apps_own_record_of_its_people_only(): void
    {
        $this->fakeSwitchboard();
        $consent = $this->sms()->requestConsent(self::PHONE, ConsentSource::Profile);
        Http::fake();

        $this->webhook(['type' => 'consent', 'status' => 'agreed', 'address' => 'sms:'.self::PHONE, 'via' => 'sms'])->assertOk();
        $this->assertTrue($consent->fresh()->isConfirmed());
        $this->assertSame('sms', $consent->fresh()->confirmed_via);
        Http::assertNothingSent();

        $this->webhook(['type' => 'consent', 'status' => 'opted_out', 'address' => 'sms:'.self::PHONE])->assertOk();
        $this->assertTrue($consent->fresh()->isOptedOut());

        $this->webhook(['type' => 'consent', 'status' => 'opted_out', 'address' => 'sms:+15555550999'])->assertOk();
        $this->assertNull(SmsConsent::forPhone('+15555550999'), 'another app\'s contact is not added to this app');
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $request) => $request->method() === 'DELETE' && $request['address'] === 'sms:'.self::PHONE);
    }

    public function test_people_who_agreed_are_shared_by_name_and_forgotten_when_they_stop_but_never_the_other_way(): void
    {
        (require __DIR__.'/../stubs/migrations/add_phone_to_users_table.php.stub')->up();
        $this->fakeSwitchboard();
        Http::fake(['switchboard.example.test/api/v1/contacts' => Http::response(['status' => 'ok'])]);

        $ann = SwitchboardUser::query()->create(['name' => 'Ann Example', 'email' => 'ann@example.test', 'password' => 'x', 'phone' => self::PHONE]);
        $this->sms()->requestConsent($ann->phone, ConsentSource::Profile, owner: $ann);
        $this->assertSame([], $this->requestsTo('/contacts'), 'nobody is shared before they agree');

        $this->webhook(['type' => 'consent', 'status' => 'agreed', 'address' => 'sms:'.self::PHONE, 'via' => 'sms'])->assertOk();
        [$shared] = $this->requestsTo('/contacts');
        $this->assertSame('PUT', $shared->method());
        $this->assertSame(['address' => 'sms:'.self::PHONE, 'name' => 'Ann Example'], $shared->data(), 'a name only, not their email');

        $ann->update(['name' => 'Ann Q. Example']);
        $this->assertSame('Ann Q. Example', collect($this->requestsTo('/contacts'))->last()['name']);

        $count = count($this->requestsTo('/contacts'));
        $ann->update(['password' => 'y']);
        $this->assertCount($count, $this->requestsTo('/contacts'), 'unrelated saves share nothing');

        $ann->update(['phone' => '+15555550777']);
        $last = collect($this->requestsTo('/contacts'))->last();
        $this->assertSame('DELETE', $last->method());
        $this->assertSame('sms:'.self::PHONE, $last['address']);

        $this->webhook(['type' => 'consent', 'status' => 'opted_out', 'address' => 'sms:'.self::PHONE])->assertOk();
        $this->assertSame('DELETE', collect($this->requestsTo('/contacts'))->last()->method());

        $this->assertSame([], $this->requestsTo('/contacts/received'), 'there is no way for contacts to flow back');
    }

    public function test_email_is_only_shared_when_the_app_lists_it_and_the_disclosure_says_names_are_shared(): void
    {
        (require __DIR__.'/../stubs/migrations/add_phone_to_users_table.php.stub')->up();
        config(['foundation.sms.switchboard.contact_fields' => ['name', 'email']]);
        $this->fakeSwitchboard();
        Http::fake(['switchboard.example.test/api/v1/contacts' => Http::response([])]);

        $ann = SwitchboardUser::query()->create(['name' => 'Ann', 'email' => 'ann@example.test', 'password' => 'x', 'phone' => self::PHONE]);
        $this->sms()->requestConsent($ann->phone, ConsentSource::Profile, owner: $ann);
        $this->webhook(['type' => 'consent', 'status' => 'agreed', 'address' => 'sms:'.self::PHONE])->assertOk();

        $this->assertSame('ann@example.test', collect($this->requestsTo('/contacts'))->last()['email']);
        $this->assertStringContainsString('Your name and number are shared with the messaging service', $this->sms()->disclosure());

        config(['foundation.sms.driver' => 'log']);
        $this->app->make(\Sunlit\Foundation\Sms\SmsManager::class)->forgetDrivers();
        $this->assertStringNotContainsString('shared with the messaging service', $this->sms()->disclosure());
    }

    public function test_a_number_that_opted_out_is_opted_out_here_at_once_and_one_this_app_already_has_is_confirmed(): void
    {
        Http::fake(['switchboard.example.test/api/v1/consent' => Http::response(['status' => 'opted_out'], 200)]);

        $consent = $this->sms()->requestConsent(self::PHONE, ConsentSource::Profile);
        $this->assertTrue($consent->isOptedOut());

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['switchboard.example.test/api/v1/consent' => Http::response(['status' => 'agreed'], 200)]);
        $other = $this->sms()->requestConsent('+15555550222', ConsentSource::Profile);
        $this->assertTrue($other->isConfirmed(), 'Switchboard says this app already has them, so the app catches up');
    }

    public function test_a_text_nobody_here_wanted_is_reported_unclaimed_so_switchboard_can_pass_it_on(): void
    {
        $this->confirmed();
        $this->fakeSwitchboard();
        $payload = ['message' => ['id' => 9, 'address' => 'sms:'.self::PHONE, 'body' => 'what time is it']];

        $this->webhook($payload)->assertOk()->assertJson(['ok' => true, 'claimed' => false]);

        $this->sms()->onReply(fn ($message) => str_contains($message->text(), 'time') ? 'Noon.' : null);
        $this->webhook($payload)->assertOk()->assertJson(['claimed' => true]);
        [$reply] = $this->requestsTo('/messages');
        $this->assertSame('Noon.', $reply['body']);

        $this->webhook(['message' => ['address' => 'sms:'.self::PHONE, 'body' => 'YES']])->assertJson(['claimed' => false]);
        $this->assertCount(1, $this->requestsTo('/messages'), 'an unclaimed text gets no reply');
    }

    public function test_the_opt_in_text_links_the_apps_terms_and_the_program_can_carry_the_registered_brand(): void
    {
        $this->fakeSwitchboard();
        config(['foundation.sms.brand' => 'Sunlit Labs']);

        $this->sms()->requestConsent(self::PHONE, ConsentSource::Profile);
        [$request] = $this->requestsTo('/consent');
        $this->assertStringStartsWith('Testapp by Sunlit Labs:', $request['body']);
        $this->assertStringEndsWith('Terms: '.url('/sms-terms'), $request['body']);

        config(['foundation.sms.brand' => 'Testapp Labs']);
        $this->assertSame('Testapp by Testapp Labs', $this->sms()->program());
        config(['foundation.sms.brand' => 'testapp']);
        $this->assertSame('Testapp', $this->sms()->program(), 'no doubling when the name already says it');

        config(['foundation.sms.driver' => 'log', 'foundation.sms.brand' => null]);
        $this->app->make(\Sunlit\Foundation\Sms\SmsManager::class)->forgetDrivers();
        $this->sms()->requestConsent('+15555550333', ConsentSource::Profile);
        $this->assertStringNotContainsString('Terms:', $this->app->make(\Sunlit\Foundation\Sms\SmsManager::class)->provider()->sent[0]['body'], 'only Switchboard texts carry it by default');
    }

    public function test_reconcile_catches_up_on_lost_webhooks_without_ever_taking_consent_away(): void
    {
        $this->fakeSwitchboard();
        $pending = $this->sms()->requestConsent('+15555550401', ConsentSource::Profile);
        $stopped = $this->sms()->requestConsent('+15555550402', ConsentSource::Profile);
        $this->sms()->confirm($stopped, 'sms', sendWelcome: false);
        $unknown = $this->sms()->requestConsent('+15555550403', ConsentSource::Profile);
        $this->sms()->confirm($unknown, 'link', sendWelcome: false);

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            'switchboard.example.test/api/v1/consent*' => function (HttpRequest $request) {
                return Http::response(match ($request['to']) {
                    'sms:+15555550401' => ['status' => 'agreed', 'via' => 'sms', 'asked_by_you' => true],
                    'sms:+15555550402' => ['status' => 'opted_out', 'via' => 'sms', 'asked_by_you' => true],
                    default => ['status' => 'none', 'asked_by_you' => false],
                });
            },
            'switchboard.example.test/api/v1/contacts' => Http::response([]),
        ]);

        $this->assertSame(0, Artisan::call('foundation:switchboard', ['--reconcile' => true]));
        $output = Artisan::output();

        $this->assertTrue($pending->fresh()->isConfirmed());
        $this->assertTrue($stopped->fresh()->isOptedOut());
        $this->assertTrue($unknown->fresh()->isConfirmed(), 'consent is never taken away');
        $this->assertStringContainsString('Checked 3: 1 confirmed, 1 opted out here.', $output);
        $this->assertStringContainsString('left alone', $output);
    }

    public function test_someone_who_texted_stop_is_told_the_way_back_and_turning_texts_off_in_the_app_withdraws_this_apps_agreement(): void
    {
        $this->fakeSwitchboard();
        Http::fake(['switchboard.example.test/api/v1/consent' => fn (HttpRequest $request) => Http::response($request->method() === 'DELETE' ? ['status' => 'revoked'] : ['status' => 'requested'], $request->method() === 'DELETE' ? 200 : 202)]);

        // STOP at the number: only START to the number turns texts back on.
        $stopped = $this->sms()->requestConsent(self::PHONE, ConsentSource::Profile);
        $this->webhook(['type' => 'consent', 'status' => 'agreed', 'address' => 'sms:'.self::PHONE, 'via' => 'sms'])->assertOk();
        $this->webhook(['type' => 'consent', 'status' => 'opted_out', 'address' => 'sms:'.self::PHONE, 'via' => 'sms'])->assertOk();
        $this->assertTrue($stopped->fresh()->optedOutByText());
        $this->assertSame([], collect($this->requestsTo('/consent'))->filter(fn ($r) => $r->method() === 'DELETE')->all(), 'STOP is Switchboard\'s, nothing to withdraw');
        $before = count($this->requestsTo('/consent'));
        $this->assertTrue($this->sms()->requestConsent(self::PHONE, ConsentSource::Profile)->isOptedOut(), 'ticking the box again asks nothing: only START brings them back');
        $this->assertCount($before, $this->requestsTo('/consent'));
        $this->assertStringContainsString('text START to the number', $this->sms()->restartInstruction());
        $this->assertStringContainsString('text START to the number', \Illuminate\Support\Facades\Blade::render('<x-foundation::sms-restart class="hint" />'));

        // Switched off in the app: this app's agreement is withdrawn, and START is not needed.
        $other = $this->sms()->requestConsent('+15555550444', ConsentSource::Profile);
        $this->sms()->confirm($other, 'link', sendWelcome: false);
        $this->sms()->optOut($other, 'web');

        $this->assertTrue($other->fresh()->isOptedOut());
        $this->assertFalse($other->fresh()->optedOutByText());
        $delete = collect($this->requestsTo('/consent'))->filter(fn ($r) => $r->method() === 'DELETE')->last();
        $this->assertSame('sms:+15555550444', $delete['to']);
    }

    public function test_an_older_switchboard_without_the_withdraw_call_does_not_get_in_the_way(): void
    {
        $this->fakeSwitchboard();
        Http::fake(['switchboard.example.test/api/v1/consent' => fn (HttpRequest $request) => $request->method() === 'DELETE' ? Http::response([], 405) : Http::response(['status' => 'requested'], 202)]);

        $consent = $this->sms()->requestConsent(self::PHONE, ConsentSource::Profile);
        $this->sms()->optOut($consent, 'web');

        $this->assertTrue($consent->fresh()->isOptedOut());
    }

    public function test_doctor_and_the_command_report_the_connection_and_send_how_the_app_is_presented(): void
    {
        $this->fakeSwitchboard();

        $check = app(Doctor::class)->run()['Switchboard'];
        $this->assertSame(Result::OK, $check->status);
        $this->assertStringContainsString('connected as haven', $check->message);

        $this->assertSame(0, Artisan::call('foundation:switchboard', ['--sync' => true]));
        $patch = collect($this->requestsTo('/client'))->last();
        $this->assertSame('PATCH', $patch->method());
        $this->assertSame('Testapp', $patch['program_name']);
        $this->assertSame(url('/sms-terms'), $patch['terms_url']);
        $this->assertSame(url('/privacy'), $patch['privacy_url']);
        $output = Artisan::output();
        $this->assertStringContainsString('did not keep: terms_url, privacy_url', $output);
        $this->assertStringContainsString(url('/sms/inbound'), $output);

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['switchboard.example.test/*' => Http::response([], 401)]);
        $this->assertSame(Result::FAIL, app(Doctor::class)->run()['Switchboard']->status);

        config(['foundation.sms.switchboard.token' => null]);
        $this->assertStringContainsString('SWITCHBOARD_TOKEN', app(Doctor::class)->run()['Switchboard']->message);

        config(['foundation.sms.driver' => 'log']);
        $this->assertSame('not used', app(Doctor::class)->run()['Switchboard']->message);
    }
}

class SwitchboardUser extends User
{
    use \Sunlit\Foundation\Sms\Concerns\ReceivesTexts;
}
