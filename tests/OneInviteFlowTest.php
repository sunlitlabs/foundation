<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunlit\Foundation\Invitations\Concerns\HasJoinCode;
use Sunlit\Foundation\Invitations\Contracts\AcceptsInvitations;
use Sunlit\Foundation\Invitations\InvitationException;
use Sunlit\Foundation\Invitations\InvitationNotification;
use Sunlit\Foundation\Invitations\Invitations;
use Sunlit\Foundation\Invitations\InviteChoice;
use Sunlit\Foundation\Invitations\InviteRules;
use Sunlit\Foundation\Invitations\Models\Invitation;
use Sunlit\Foundation\Invitations\PendingInvite;
use Sunlit\Foundation\Invitations\Signup;
use Sunlit\Foundation\Sms\Providers\LogProvider;
use Sunlit\Foundation\Sms\Sms;
use Sunlit\Foundation\Sms\SmsManager;

class House extends Model implements AcceptsInvitations
{
    use HasJoinCode;

    protected $guarded = [];

    public function invitationLabel(): string
    {
        return $this->name;
    }

    public function acceptInvitation(Model $user, ?Invitation $invitation): ?string
    {
        $this->forceFill(['joined' => trim($this->joined.' '.$user->email.':'.($invitation?->data['role_id'] ?? 'default'))])->save();

        if ($this->code_makes_admin && $invitation === null) {
            $this->forceFill(['admin_id' => $user->getKey()])->save();
        }

        return url('/houses/'.$this->getKey());
    }

    public function invitationHost(): ?Model
    {
        return InvitedUser::query()->find($this->owner_id);
    }

    public function isAdmin(Model $user): bool
    {
        return in_array($user->getKey(), [$this->owner_id, $this->admin_id]);
    }
}

class HouseRules extends InviteRules
{
    public static bool $needsAccount = true;

    public function mayInvite(Model $by, Model $subject): bool
    {
        return $subject instanceof House && $subject->isAdmin($by);
    }

    public function choices(Model $by, ?Model $subject): array
    {
        return $subject ? [new InviteChoice('role_id', 'Role', [1 => 'Family', 2 => 'Babysitter'], default: 1)] : [];
    }

    public function inviteeName(Invitation $invitation): string
    {
        return $invitation->name ?? 'New '.mb_strtolower($invitation->data['chosen'][0] ?? 'person');
    }

    public function needsAccount(?Invitation $invitation, ?Model $subject): bool
    {
        return self::$needsAccount;
    }

    public function guestUrl(?Invitation $invitation, ?Model $subject): ?string
    {
        return url('/my-page/'.($invitation?->getKey() ?? 'code').'/'.$subject->getKey());
    }
}

class OneInviteFlowTest extends TestCase
{
    /** @var list<class-string> */
    private array $codeClasses = [];

    private const PHONE = '+15555550123';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('foundation.sms.routes', true);
        $app['config']->set('foundation.invitations.enabled', true);
        $app['config']->set('foundation.invitations.one_flow', true);
        $app['config']->set('foundation.invitations.rules', HouseRules::class);
        $app['config']->set('foundation.invitations.inviters', 'members');
        $app['config']->set('auth.providers.users.model', InvitedUser::class);
        $app['config']->set('foundation.setup.registration.key', 'registration.mode');
        $app['config']->set('foundation.setup.registration.default', 'invite');
        $app['config']->set('mail.default', 'array');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();
        (require __DIR__.'/../database/invitations/2026_12_12_000001_create_foundation_invitations_table.php')->up();
        (require __DIR__.'/../stubs/migrations/create_sms_consents_table.php.stub')->up();
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
        $router->get('/register', fn () => 'register')->name('register');
        $router->get('/dashboard', fn () => 'home')->name('dashboard');
        $router->get('/join/{code}', fn (string $code) => app(Invitations::class)->followCode($code))->middleware('web');
        $router->get('/houses/{id}/people', fn (string $id) => Blade::render('<x-foundation::invite-someone :subject="$house" />', ['house' => House::findOrFail($id)]))->middleware('web');
    }

    protected function setUp(): void
    {
        parent::setUp();

        require_once __DIR__.'/InvitationFlowTest.php';
        HouseRules::$needsAccount = true;
        Schema::table('users', fn ($table) => $table->timestamp('approved_at')->nullable());
        Schema::create('houses', function ($table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->boolean('code_makes_admin')->default(false);
            $table->string('invite_code')->unique();
            $table->boolean('invites_enabled')->default(true);
            $table->string('joined')->default('');
            $table->timestamps();
        });
        $this->codeClasses = (new \ReflectionProperty(Invitations::class, 'codeClasses'))->getValue();
        (new \ReflectionProperty(Invitations::class, 'codeClasses'))->setValue(null, []);
        Invitations::codes(House::class);
    }

    protected function tearDown(): void
    {
        // Static, so other tests would look for a houses table.
        (new \ReflectionProperty(Invitations::class, 'codeClasses'))->setValue(null, $this->codeClasses);
        parent::tearDown();
    }

    private function person(array $attributes = []): InvitedUser
    {
        return InvitedUser::query()->create($attributes + ['name' => 'Ada', 'email' => uniqid().'@example.test', 'password' => 'secret-password', 'approved_at' => now()]);
    }

    private function house(?InvitedUser $owner = null): House
    {
        return House::query()->create(['name' => 'Oak Street', 'owner_id' => ($owner ?? $this->person())->id, 'invite_code' => House::newJoinCode()])->fresh();
    }

    /** Press Invite on the page the component is in, with the subject that page rendered. */
    private function press(InvitedUser $by, House $house, array $input, string $to = '/invitations/invite'): TestResponse
    {
        $page = '/houses/'.$house->id.'/people';

        return $this->actingAs($by)->from($page)->post($to, $input + ['subject' => $this->sealedOn($page)]);
    }

    private function sealedOn(string $page): string
    {
        preg_match('/name="subject" value="([^"]+)"/', $this->get($page)->assertOk()->getContent(), $match);

        return $match[1];
    }

    private function invite(string $via, House $house): Invitation
    {
        $this->press($house->invitationHost(), $house, [
            'invite_via' => $via, 'invite_choices' => ['role_id' => '2'],
            // Both filled, as when someone changes their mind: only the picked one is used.
            'invite_email' => 'bo@example.test', 'invite_phone' => self::PHONE,
        ])->assertRedirect('/houses/'.$house->id.'/people#invite-someone')->assertSessionHasNoErrors();
        Auth::logout();
        Auth::forgetGuards(); // the next visitor is another request in real life
        session()->flush();

        return Invitation::query()->sole();
    }

    private function details(): array
    {
        return ['name' => 'Bo', 'email' => 'bo@example.test', 'password' => 'secret-password'];
    }

    public static function ways(): array
    {
        return ['text' => ['text'], 'email' => ['email'], 'link' => ['link'], 'qr' => ['qr']];
    }

    #[DataProvider('ways')]
    public function test_each_way_makes_the_same_invitation(string $via): void
    {
        $this->freezeSecond();
        Notification::fake();
        $house = $this->house();
        $invitation = $this->invite($via, $house);

        $this->assertSame(['role_id' => '2', 'chosen' => ['Babysitter']], $invitation->data);
        $this->assertTrue($invitation->subject->is($house));
        $this->assertTrue($invitation->expires_at->equalTo(now()->addDays(14)));
        $this->assertSame($via === 'email' ? 'bo@example.test' : null, $invitation->email);
        $this->assertSame($via === 'text' ? self::PHONE : null, $invitation->phone);
        Notification::assertSentOnDemandTimes(InvitationNotification::class, $via === 'email' ? 1 : 0);

        // It is in the one list, called what the app says.
        $this->actingAs($house->invitationHost())->get('/houses/'.$house->id.'/people')
            ->assertSee('New babysitter')->assertSee($via === 'email' ? 'bo@example.test' : ($via === 'text' ? self::PHONE : 'Babysitter'))->assertSee($invitation->url(), false)->assertSee('Cancel invitation');
    }

    #[DataProvider('ways')]
    public function test_each_way_has_the_same_steps_with_an_account_needed(string $via): void
    {
        $invitation = $this->invite($via, $house = $this->house());
        $path = '/invite/'.$invitation->token;

        $this->get($path)->assertOk()->assertSee('Ada invited you to Oak Street')->assertSee('Babysitter')
            ->assertSee('Create an account')->assertSee('Log in')->assertDontSee('Continue without an account')->assertDontSee('bo@example.test');
        $this->assertNull(PendingInvite::get('token'), 'looking does nothing');
        $this->post($path.'/answer', ['choice' => 'guest'])->assertRedirect($path);

        $this->post($path.'/answer', ['choice' => 'register'])->assertRedirect('/register');
        $result = app(Signup::class)->register($this->details());

        $this->assertSame(url('/houses/'.$house->id), $result->url);
        $this->assertSame('bo@example.test:2', $house->fresh()->joined);
        $this->assertSame('accepted', $invitation->fresh()->status());

        // The link opened again by the same person is not an error.
        $this->get($path)->assertRedirect('/dashboard')->assertSessionHas('status', 'You have already accepted this invitation.');
    }

    #[DataProvider('ways')]
    public function test_each_way_has_the_same_steps_without_an_account(string $via): void
    {
        HouseRules::$needsAccount = false;
        $invitation = $this->invite($via, $house = $this->house());
        $path = '/invite/'.$invitation->token;

        $this->get($path)->assertOk()->assertSee('Create an account')->assertSee('Log in')->assertSee('Continue without an account');
        foreach ([1, 2] as $time) {
            $this->post($path.'/answer', ['choice' => 'guest'])->assertRedirect('/my-page/'.$invitation->id.'/'.$house->id);
        }
        $this->assertSame('', $house->fresh()->joined);
        $this->assertSame('pending', $invitation->fresh()->status());
        $this->assertArrayHasKey('guest_at', $invitation->fresh()->data);

        // An account later, from the same link.
        $this->post($path.'/answer', ['choice' => 'register'])->assertRedirect('/register');
        app(Signup::class)->register($this->details());
        $this->assertSame('bo@example.test:2', $house->fresh()->joined);
    }

    #[DataProvider('ways')]
    public function test_each_way_is_accepted_by_someone_signed_in(string $via): void
    {
        HouseRules::$needsAccount = false;
        $invitation = $this->invite($via, $house = $this->house());
        $path = '/invite/'.$invitation->token;
        $bo = $this->person(['name' => 'Bo', 'email' => 'bo@example.test']);

        $this->actingAs($bo)->get($path)->assertOk()->assertSee('Accept')->assertSee('signed in as Bo')
            ->assertDontSee('Create an account')->assertDontSee('Continue without an account');
        $this->assertSame('pending', $invitation->fresh()->status(), 'opening the link accepts nothing');

        $this->post($path.'/answer', ['choice' => 'accept'])->assertRedirect('/houses/'.$house->id);
        $this->assertSame('bo@example.test:2', $house->fresh()->joined);
    }

    public function test_logging_in_from_the_page_accepts(): void
    {
        $invitation = $this->invite('link', $house = $this->house());
        $bo = $this->person(['email' => 'bo@example.test']);

        $this->post('/invite/'.$invitation->token.'/answer', ['choice' => 'login'])->assertRedirect('/login');
        Auth::login($bo);

        $this->assertSame('bo@example.test:2', $house->fresh()->joined);
        $this->assertSame(url('/houses/'.$house->id), session('url.intended'));
    }

    public function test_an_emailed_invitation_opened_by_another_account_says_so(): void
    {
        $invitation = $this->invite('email', $house = $this->house());
        $other = $this->person();

        $this->post('/invite/'.$invitation->token.'/answer', ['choice' => 'login']);
        Auth::login($other);
        $this->assertSame($invitation->url(), session('url.intended'));

        $this->get('/invite/'.$invitation->token)->assertOk()->assertSee('sent to a different email address')->assertDontSee('value="accept"', false);
        $this->post('/invite/'.$invitation->token.'/answer', ['choice' => 'accept'])->assertSessionHas('invite_error');
        $this->assertSame('', $house->fresh()->joined);
    }

    public function test_the_reusable_link_follows_the_same_steps(): void
    {
        HouseRules::$needsAccount = false;
        $house = $this->house();
        $path = '/invite/join/'.$house->invite_code;

        $this->get('/join/'.$house->invite_code)->assertRedirect($path);
        $this->get($path)->assertOk()->assertSee('Ada invited you to Oak Street')
            ->assertSee('Create an account')->assertSee('Log in')->assertSee('Continue without an account');
        $this->post($path, ['choice' => 'guest'])->assertRedirect('/my-page/code/'.$house->id);

        // Several people use it.
        foreach (['bo@example.test', 'cy@example.test'] as $email) {
            $this->post($path, ['choice' => 'register'])->assertRedirect('/register');
            app(Signup::class)->register(['email' => $email] + $this->details());
            Auth::logout();
        }
        $dee = $this->person(['email' => 'dee@example.test']);
        $this->actingAs($dee)->get('/join/'.$house->invite_code)->assertRedirect($path);
        $this->get($path)->assertSee('Accept');
        $this->assertStringNotContainsString('dee', $house->fresh()->joined);
        $this->post($path, ['choice' => 'accept'])->assertRedirect('/houses/'.$house->id);

        $this->assertSame('bo@example.test:default cy@example.test:default dee@example.test:default', $house->fresh()->joined);

        HouseRules::$needsAccount = true;
        Auth::logout();
        $this->get($path)->assertDontSee('Continue without an account');
    }

    public function test_the_reusable_link_can_be_turned_off_and_replaced(): void
    {
        $house = $this->house();
        $owner = $house->invitationHost();
        $code = $house->invite_code;

        $this->actingAs($owner)->get('/houses/'.$house->id.'/people')->assertSee('One link for several people')->assertSee('/invite/join/'.$code);
        $this->press($owner, $house, ['do' => 'off'], '/invitations/link')->assertRedirect();
        $this->get('/invite/join/'.$code)->assertStatus(410)->assertSee('no longer works');
        $this->press($owner, $house, ['do' => 'on'], '/invitations/link');
        $this->get('/invite/join/'.$code)->assertOk();
        $this->press($owner, $house, ['do' => 'replace'], '/invitations/link');
        $this->get('/invite/join/'.$code)->assertStatus(410);
        $this->get('/invite/join/'.$house->fresh()->invite_code)->assertOk();
    }

    public function test_the_reusable_link_never_makes_an_admin(): void
    {
        $house = $this->house();
        $house->forceFill(['code_makes_admin' => true])->save();
        $path = '/invite/join/'.$house->invite_code;

        $this->actingAs($this->person())->post($path, ['choice' => 'accept'])->assertRedirect($path)->assertSessionHas('invite_error');
        $this->assertNull($house->fresh()->admin_id);
        $this->assertSame('', $house->fresh()->joined);

        // Someone who already is one just goes in.
        $this->actingAs($house->invitationHost())->post($path, ['choice' => 'accept'])->assertRedirect('/houses/'.$house->id);
    }

    public function test_resending_and_cancelling_keep_to_one_invitation(): void
    {
        Notification::fake();
        app(Invitations::class)->setLimit(1);
        $ann = $this->person();
        $seal = \Sunlit\Foundation\Http\Controllers\InviteSomeoneController::seal(null);

        $this->actingAs($ann)->get('/invitations')->assertOk()->assertSee('1 invitation left')->assertSee('How will you send it?');
        $this->post('/invitations/invite', ['subject' => $seal, 'invite_via' => 'email', 'invite_email' => 'bo@example.test'])->assertSessionHasNoErrors();
        $invitation = Invitation::query()->sole();
        $this->assertNull($invitation->subject_type);

        $this->post('/invitations/'.$invitation->id.'/resend', ['subject' => $seal])->assertRedirect();
        Notification::assertSentOnDemandTimes(InvitationNotification::class, 2);
        $this->assertSame(1, Invitation::query()->count());
        $this->assertSame(0, app(Invitations::class)->remaining($ann));
        $this->post('/invitations/invite', ['subject' => $seal, 'invite_via' => 'link'])->assertSessionHasErrorsIn('foundationInvite', 'invite');
        $this->get('/invitations')->assertSee('used all of your invitations')->assertSee('Send again');

        $this->actingAs($this->person())->post('/invitations/'.$invitation->id.'/cancel', ['subject' => $seal])->assertNotFound();
        $this->actingAs($ann)->post('/invitations/'.$invitation->id.'/cancel', ['subject' => $seal])->assertRedirect();
        $this->assertSame('revoked', $invitation->fresh()->status());
        $this->assertSame(1, app(Invitations::class)->remaining($ann));
        Auth::logout();
        $this->get('/invite/'.$invitation->token)->assertStatus(410)->assertSee('no longer works');
    }

    public function test_only_people_the_app_lets_may_invite_into_a_subject_and_only_with_its_choices(): void
    {
        $house = $this->house();
        $owner = $house->invitationHost();
        $stranger = $this->person();
        $seal = \Sunlit\Foundation\Http\Controllers\InviteSomeoneController::seal($house);

        $this->actingAs($stranger)->get('/houses/'.$house->id.'/people')->assertDontSee('Invite someone');
        $this->post('/invitations/invite', ['subject' => $seal, 'invite_via' => 'link'])->assertNotFound();
        $this->post('/invitations/link', ['subject' => $seal, 'do' => 'off'])->assertNotFound();
        $this->post('/invitations/invite', ['subject' => 'made-up', 'invite_via' => 'link'])->assertNotFound();

        $this->press($owner, $house, ['invite_via' => 'link', 'invite_choices' => ['role_id' => '9']])->assertSessionHasErrorsIn('foundationInvite', 'invite');
        $this->press($owner, $house, ['invite_via' => 'text'])->assertSessionHasErrorsIn('foundationInvite', 'invite_phone');
        $this->press($owner, $house, ['invite_via' => 'email', 'invite_email' => 'no'])->assertSessionHasErrorsIn('foundationInvite', 'invite_email');
        $this->get('/houses/'.$house->id.'/people')->assertSee('must be a valid email address');
        $this->assertSame(0, Invitation::query()->count());

        // Someone else who may invite here handles the same list.
        $invitation = app(Invitations::class)->invite($owner, $house, 'link');
        $helper = $this->person();
        $house->forceFill(['admin_id' => $helper->id])->save();
        $this->press($helper, $house, [], '/invitations/'.$invitation->id.'/cancel')->assertRedirect();
        $this->assertSame('revoked', $invitation->fresh()->status());
    }

    public function test_a_first_text_waits_for_yes_and_the_link_can_be_shared_meanwhile(): void
    {
        $provider = new LogProvider;
        app(SmsManager::class)->extend('recorder', fn () => $provider);
        config(['foundation.sms.driver' => 'recorder']);
        $house = $this->house();
        $invitation = $this->invite('text', $house);

        $this->assertNotNull($invitation->text_pending_at);
        $this->assertCount(1, $provider->sent);
        $this->assertStringNotContainsString($invitation->url(), $provider->sent[0]['body'], 'the first text only asks');
        $this->actingAs($house->invitationHost())->get('/houses/'.$house->id.'/people')
            ->assertSee('Waiting for YES')->assertSee('Share link or show QR code')->assertSee($invitation->url(), false)->assertSee('Send again');

        app(Sms::class)->confirm(self::PHONE, 'reply', sendWelcome: false);
        $this->assertStringContainsString($invitation->url(), end($provider->sent)['body']);
        $this->assertNull($invitation->fresh()->text_pending_at);
    }

    public function test_links_made_before_it_was_turned_on_still_work(): void
    {
        config(['foundation.invitations.one_flow' => false]);
        $house = $this->house();
        $old = app(Invitations::class)->create($house->invitationHost(), ['subject' => $house, 'data' => ['role_id' => 1]]);
        $this->get('/invite/'.$old->token)->assertRedirect('/register');
        session()->flush();

        config(['foundation.invitations.one_flow' => true]);
        $this->get('/invite/'.$old->token)->assertOk()->assertSee('Ada invited you to Oak Street');
        $this->actingAs($this->person())->post('/invite/'.$old->token.'/answer', ['choice' => 'accept'])->assertRedirect('/houses/'.$house->id);
        $this->assertSame('accepted', $old->fresh()->status());
    }

    public function test_an_invitation_to_something_deleted_says_so(): void
    {
        $invitation = $this->invite('link', $house = $this->house());
        $house->delete();

        $this->get('/invite/'.$invitation->token)->assertStatus(410);
    }

    public function test_by_default_an_app_lets_nobody_invite_into_its_things_and_every_link_needs_an_account(): void
    {
        config(['foundation.invitations.rules' => null]);
        $house = $this->house();

        $this->assertFalse(app(Invitations::class)->mayInviteTo($house->invitationHost(), $house));
        $this->assertFalse(app(Invitations::class)->allowsGuest(null, $house));
        $this->expectException(InvitationException::class);
        app(Invitations::class)->continueAsGuest(null, $house);
    }
}
