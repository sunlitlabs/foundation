<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Sunlit\Foundation\Admin\HasAdminFlag;
use Sunlit\Foundation\Invitations\Concerns\HasJoinCode;
use Sunlit\Foundation\Invitations\Contracts\AcceptsInvitations;
use Sunlit\Foundation\Invitations\InvitationException;
use Sunlit\Foundation\Invitations\InvitationNotification;
use Sunlit\Foundation\Invitations\Invitations;
use Sunlit\Foundation\Invitations\Models\Invitation;
use Sunlit\Foundation\Invitations\PendingInvite;
use Sunlit\Foundation\Invitations\Signup;
use Sunlit\Foundation\Registration\Concerns\HasApproval;
use Sunlit\Foundation\Registration\Registration;
use Sunlit\Foundation\Registration\RegistrationMode;

class InvitedUser extends Authenticatable
{
    use HasAdminFlag, HasApproval, Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_admin' => 'boolean'];
    }
}

class Club extends Model implements AcceptsInvitations
{
    use HasJoinCode;

    protected $guarded = [];

    public function invitationLabel(): string
    {
        return $this->name;
    }

    public function acceptInvitation(Model $user, ?Invitation $invitation): ?string
    {
        $this->forceFill(['joined' => trim($this->joined.' '.$user->email)])->save();

        return url('/clubs/'.$this->getKey());
    }

    public function invitationHost(): ?Model
    {
        return $this->owner_id ? InvitedUser::query()->find($this->owner_id) : null;
    }
}

class InvitationFlowTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('foundation.invitations.enabled', true);
        $app['config']->set('auth.providers.users.model', InvitedUser::class);
        $app['config']->set('foundation.setup.registration.key', 'registration.mode');
        $app['config']->set('foundation.setup.registration.default', 'invite');
        $app['config']->set('mail.default', 'array');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();
        (require __DIR__.'/../database/invitations/2026_12_12_000001_create_foundation_invitations_table.php')->up();
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
        $router->get('/register', fn () => 'register')->name('register');
        $router->get('/dashboard', fn () => 'home')->name('dashboard');
        $router->get('/join/{code}', fn (string $code) => app(Invitations::class)->followCode($code))->middleware('web');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('users', fn ($table) => $table->timestamp('approved_at')->nullable());
        Schema::create('clubs', function ($table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('invite_code')->unique();
            $table->boolean('invites_enabled')->default(true);
            $table->string('joined')->default('');
            $table->timestamps();
        });
        Invitations::codes(Club::class);
    }

    private function person(array $attributes = []): InvitedUser
    {
        return InvitedUser::query()->create($attributes + ['name' => 'Ann', 'email' => uniqid().'@example.test', 'password' => 'secret-password', 'approved_at' => now()]);
    }

    private function mode(RegistrationMode $mode): void
    {
        app(Registration::class)->setMode($mode);
    }

    private function details(string $email = 'new@example.test'): array
    {
        return ['name' => 'Bo', 'email' => $email, 'password' => 'secret-password'];
    }

    public function test_an_admin_invitation_makes_an_account_in_every_mode(): void
    {
        $admin = $this->person(['is_admin' => true]);

        foreach (RegistrationMode::cases() as $i => $mode) {
            $this->mode($mode);
            $invitation = app(Invitations::class)->create($admin, ['name' => 'Bo']);

            $this->get('/invite/'.$invitation->token)->assertRedirect('/register');
            $result = app(Signup::class)->register($this->details("bo{$i}@example.test"));

            $this->assertTrue($result->approved, $mode->value);
            $this->assertTrue(Auth::check());
            $this->assertSame('accepted', $invitation->fresh()->status());
            Auth::logout();
        }
    }

    public function test_without_an_invitation_sign_up_follows_the_mode(): void
    {
        $this->person();

        $this->mode(RegistrationMode::InviteOnly);
        $this->assertFalse(app(Signup::class)->allowed());

        $this->mode(RegistrationMode::Approval);
        $result = app(Signup::class)->register($this->details());
        $this->assertFalse($result->approved);
        $this->assertFalse(Auth::check());

        $this->mode(RegistrationMode::Closed);
        $this->expectException(InvitationException::class);
        app(Signup::class)->register($this->details('other@example.test'));
    }

    public function test_members_invite_only_when_allowed_and_only_so_many(): void
    {
        $member = $this->person();
        $invitations = app(Invitations::class);
        $this->mode(RegistrationMode::InviteOnly);

        $this->assertFalse($invitations->mayInvite($member));
        $this->actingAs($member)->get('/invitations')->assertNotFound();

        $invitations->setInviters(Invitations::MEMBERS);
        $invitations->setLimit(1);
        $this->actingAs($member)->get('/invitations')->assertOk()->assertSee('1 invitation left');

        $this->actingAs($member)->post('/invitations', ['name' => 'Bo'])->assertRedirect('/invitations');
        $this->assertSame(0, $invitations->remaining($member));
        $this->actingAs($member)->post('/invitations', ['name' => 'Cy'])->assertSessionHasErrors('email');

        $invitation = Invitation::query()->sole();
        $this->actingAs($member)->delete('/invitations/'.$invitation->id)->assertRedirect();
        $this->assertSame(1, $invitations->remaining($member), 'a withdrawn invitation frees the place');
    }

    public function test_an_account_made_by_a_members_invitation_counts_against_them(): void
    {
        $member = $this->person();
        $invitations = app(Invitations::class);
        $this->mode(RegistrationMode::InviteOnly);
        $invitations->setInviters(Invitations::MEMBERS);
        $invitations->setLimit(1);
        $invitation = $invitations->create($member);

        $this->get('/invite/'.$invitation->token)->assertRedirect('/register');
        app(Signup::class)->register($this->details());

        $this->assertSame(0, $invitations->remaining($member));
    }

    public function test_a_join_code_brings_a_new_person_in_when_its_owner_may_invite(): void
    {
        $owner = $this->person();
        $club = Club::query()->create(['name' => 'Chess', 'owner_id' => $owner->id, 'invite_code' => Club::newJoinCode()]);
        $this->mode(RegistrationMode::InviteOnly);

        // Only admins invite: the code cannot make an account, so it goes to the login page.
        $this->get('/join/'.$club->invite_code)->assertRedirect('/login');
        $this->assertFalse(app(Signup::class)->allowed());

        app(Invitations::class)->setInviters(Invitations::MEMBERS);
        $this->get('/join/'.$club->invite_code)->assertRedirect('/register');
        $result = app(Signup::class)->register($this->details());

        $this->assertSame(url('/clubs/'.$club->id), $result->url);
        $this->assertStringContainsString('new@example.test', $club->fresh()->joined);
        $this->assertSame(1, Invitation::query()->where('inviter_id', (string) $owner->id)->where('created_account', true)->count());
    }

    public function test_logging_in_uses_what_was_waiting(): void
    {
        $member = $this->person(['approved_at' => null]);
        $club = Club::query()->create(['name' => 'Chess', 'invite_code' => Club::newJoinCode()]);
        $this->mode(RegistrationMode::Approval);

        $this->get('/join/'.$club->invite_code);
        Auth::login($member);

        $this->assertStringContainsString($member->email, $club->fresh()->joined);
        $this->assertSame(url('/clubs/'.$club->id), session('url.intended'));
        $this->assertNotNull($member->fresh()->approved_at, 'an invitation that opens sign-up approves too');
        $this->assertNull(PendingInvite::get());
    }

    public function test_an_invitation_for_an_email_is_for_that_email(): void
    {
        $invitation = app(Invitations::class)->create($this->person(['is_admin' => true]), ['email' => 'bo@example.test']);
        $this->get('/invite/'.$invitation->token);

        $this->expectException(InvitationException::class);
        app(Signup::class)->register($this->details('someone@example.test'));
    }

    public function test_a_guest_link_follows_the_guest_setting_whatever_the_mode(): void
    {
        $this->person();
        $this->mode(RegistrationMode::Closed);
        $invitations = app(Invitations::class);
        $invitation = $invitations->create(null, ['data' => ['guest' => true]]);

        $this->assertTrue($invitations->opensSignup($invitation));
        $invitations->setGuestsMayUpgrade(false);
        $this->assertFalse($invitations->opensSignup($invitation));

        $required = $invitations->create(null, ['data' => ['guest' => true, 'required' => true]]);
        $this->assertTrue($invitations->opensSignup($required));
    }

    public function test_an_added_person_chooses_their_password_from_their_link(): void
    {
        Notification::fake();
        $admin = $this->person(['is_admin' => true]);

        $this->actingAs($admin)->post('/admin/system/users', ['name' => 'Bo', 'email' => 'bo@example.test', 'send' => 1])
            ->assertSessionHas('added_link');
        $link = session('added_link');
        Notification::assertSentOnDemand(InvitationNotification::class);
        Auth::logout();

        $path = parse_url($link, PHP_URL_PATH);
        $this->get($path)->assertOk()->assertSee('Choose a password');
        $this->post($path, ['password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])->assertRedirect(url('/dashboard'));

        $this->assertSame('bo@example.test', Auth::user()->email);
        Auth::logout();
        $this->get($path)->assertRedirect('/login');
    }

    public function test_admins_manage_every_invitation_and_the_site_settings_save(): void
    {
        $admin = $this->person(['is_admin' => true]);
        $invitation = app(Invitations::class)->create($admin, ['name' => 'Bo']);

        $this->actingAs($this->person())->get('/admin/system/invitations')->assertNotFound();
        $this->actingAs($admin)->get('/admin/system')->assertSee('/admin/system/invitations', false);
        $this->actingAs($admin)->get('/admin/system/invitations')->assertOk()->assertSee('Bo');
        $this->actingAs($admin)->delete('/admin/system/invitations/'.$invitation->id)->assertRedirect();
        $this->assertSame('revoked', $invitation->fresh()->status());

        $this->actingAs($admin)->post('/admin/system/site', ['registration_mode' => 'open', 'inviters' => 'members', 'invite_limit' => 3, 'guest_accounts_shown' => 1])->assertSessionHasNoErrors();
        $this->assertSame(Invitations::MEMBERS, app(Invitations::class)->inviters());
        $this->assertSame(3, app(Invitations::class)->limit());
        $this->assertFalse(app(Invitations::class)->guestsMayUpgrade());
    }

    private function mailText(Invitation $invitation): string
    {
        $mail = (new InvitationNotification($invitation))->toMail(new \Illuminate\Notifications\AnonymousNotifiable);
        $text = $mail->view['text'];

        return (string) $text();
    }

    public function test_the_invitation_email_names_the_inviter_and_the_place(): void
    {
        $ada = $this->person(['name' => 'Ada']);
        $club = Club::query()->create(['name' => 'Acme', 'invite_code' => 'ACME1', 'owner_id' => $ada->id]);
        $invitation = app(Invitations::class)->create($ada, ['email' => 'bo@example.test', 'subject' => $club]);
        $notification = new InvitationNotification($invitation);
        $site = app(Registration::class)->name();

        $mail = $notification->toMail(new \Illuminate\Notifications\AnonymousNotifiable);
        $this->assertSame("Ada invited you to Acme on {$site}", $mail->subject);

        $text = $this->mailText($invitation);
        $this->assertStringContainsString("Ada invited you to Acme on {$site}:", $text);
        $this->assertStringContainsString($invitation->url(), $text);
        $this->assertStringNotContainsString(config('app.name').': http', $text);
        $this->assertStringStartsWith('Ada invited you', $text);

        $html = (string) $mail->view['html'](['message' => null]);
        $this->assertStringContainsString('Ada invited you to Acme', $html);
        $this->assertStringContainsString($invitation->url(), $html);
    }

    public function test_the_invitation_email_subject_falls_back_without_an_inviter_or_place(): void
    {
        $site = app(Registration::class)->name();
        $ada = $this->person(['name' => 'Ada', 'is_admin' => true]);
        $club = Club::query()->create(['name' => 'Acme', 'invite_code' => 'ACME2']);
        $anon = new \Illuminate\Notifications\AnonymousNotifiable;

        $noInviter = app(Invitations::class)->create(null, ['subject' => $club]);
        $noPlace = app(Invitations::class)->create($ada, ['email' => 'x@example.test']);

        $this->assertSame("You are invited to {$site}", (new InvitationNotification($noInviter))->toMail($anon)->subject);
        $this->assertSame("You are invited to {$site}", (new InvitationNotification($noPlace))->toMail($anon)->subject);
        $this->assertStringContainsString("Ada invited you to {$site}:", $this->mailText($noPlace));
    }

    public function test_pending_invitations_offer_copy_link_and_finished_ones_do_not(): void
    {
        $admin = $this->person(['is_admin' => true]);
        $pending = app(Invitations::class)->create($admin, ['name' => 'Bo']);
        $done = app(Invitations::class)->create($admin, ['name' => 'Cy']);
        $done->forceFill(['accepted_at' => now()])->save();

        $page = $this->actingAs($admin)->get('/admin/system/invitations')->assertOk();
        $page->assertSee('Copy link');
        $this->assertSame(1, substr_count($page->getContent(), 'data-foundation-copy-link'));
        $page->assertSee($pending->url(), false);
        $this->actingAs($admin)->get('/invitations')->assertOk()->assertSee('Copy link');
    }
}
