<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\SanctumServiceProvider;
use Sunlit\Foundation\FoundationServiceProvider;
use Sunlit\Foundation\Invitations\Concerns\HasJoinCode;
use Sunlit\Foundation\Invitations\JoinCode;
use Sunlit\Foundation\Invitations\PendingInvite;

class InvitationsAndTokensTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [FoundationServiceProvider::class, SanctumServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.mcp.tokens.routes', true);
        $app['config']->set('foundation.mcp.access', 'users');
        $app['config']->set('auth.providers.users.model', TokenUser::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('invite_code')->unique();
            $table->boolean('invites_enabled')->default(true);
        });

        foreach (glob(__DIR__.'/../vendor/laravel/sanctum/database/migrations/*.php') as $migration) {
            (require $migration)->up();
        }
    }

    public function test_join_codes_are_unique_normalised_and_read_from_links(): void
    {
        $seen = ['TAKEN123'];
        $code = JoinCode::generate(fn ($c) => in_array($c, $seen, true));
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $code);

        $this->assertSame('AB12CD34', JoinCode::normalize('  ab12cd34 '));
        $this->assertSame('AB12CD34', JoinCode::fromPasted('https://app.example.test/join/ab12cd34?x=1'));
        $this->assertSame('AB12CD34', JoinCode::fromPasted('ab12cd34'));
        $this->assertSame('XY', JoinCode::fromPasted('https://app.example.test/c/xy', 'c'));
    }

    public function test_a_tenant_is_found_by_its_code_only_while_invites_are_on(): void
    {
        $team = JoinTeam::query()->create(['name' => 'Ravens', 'invite_code' => JoinTeam::newJoinCode()]);

        $this->assertTrue(JoinTeam::findByJoinCode(strtolower($team->invite_code))->is($team));

        $old = $team->invite_code;
        $new = $team->regenerateJoinCode();
        $this->assertNotSame($old, $new);
        $this->assertNull(JoinTeam::findByJoinCode($old));

        $team->update(['invites_enabled' => false]);
        $this->assertFalse($team->joinsEnabled());
        $this->assertNull(JoinTeam::findByJoinCode($new));
    }

    public function test_a_pending_invite_waits_in_the_session_and_is_redeemed_once(): void
    {
        PendingInvite::remember(' ab12cd34 ');
        PendingInvite::remember('Token-abc', 'token');

        $this->assertSame('AB12CD34', PendingInvite::get());
        $this->assertSame('Token-abc', PendingInvite::pull('token'));
        $this->assertNull(PendingInvite::pull('token'));
        $this->assertSame('AB12CD34', PendingInvite::pull());
        $this->assertNull(PendingInvite::get());
    }

    public function test_the_invite_card_shows_the_qr_code_and_code_only_while_enabled(): void
    {
        if (! class_exists(\BaconQrCode\Writer::class)) {
            $this->markTestSkipped('bacon/bacon-qr-code is not installed.');
        }

        $on = Blade::render('<x-foundation::invite-card url="https://app.example.test/join/AB12" code="AB12" class="card"><x-slot:actions><button>New code</button></x-slot:actions></x-foundation::invite-card>');
        $this->assertStringContainsString('<svg', $on);
        $this->assertStringContainsString('Share link', $on);
        $this->assertStringContainsString('New code', $on);
        $this->assertStringContainsString('class="space-y-4 card"', $on);

        $off = Blade::render('<x-foundation::invite-card url="https://app.example.test/join/AB12" code="AB12" :enabled="false" />');
        $this->assertStringNotContainsString('<svg', $off);
        $this->assertStringContainsString('line-through', $off);

        $this->assertStringContainsString('sm:flex-row', $on);
        $stacked = Blade::render('<x-foundation::invite-card url="https://app.example.test/join/AB12" code="AB12" stacked />');
        $this->assertStringNotContainsString('sm:flex-row', $stacked);
        $this->assertStringNotContainsString('sm:mx-0', $stacked);
    }

    public function test_users_create_read_only_or_write_tokens_and_revoke_their_own(): void
    {
        $ann = TokenUser::query()->create(['name' => 'Ann', 'email' => 'ann@example.test', 'password' => 'x']);
        $bob = TokenUser::query()->create(['name' => 'Bob', 'email' => 'bob@example.test', 'password' => 'x']);

        $this->post('/access-tokens', ['token_name' => 'x'])->assertRedirect();
        $this->assertSame(0, $ann->tokens()->count(), 'guests cannot create tokens');

        $this->actingAs($ann)->from('/profile')->post('/access-tokens', ['token_name' => 'Laptop'])
            ->assertRedirect('/profile#access-tokens')
            ->assertSessionHas('foundation.access_token');
        $this->actingAs($ann)->post('/access-tokens', ['token_name' => 'Server', 'can_write' => '1']);
        $this->actingAs($ann)->post('/access-tokens', ['token_name' => ''])->assertSessionHasErrorsIn('accessToken', 'token_name');

        $this->assertSame(['read'], $ann->tokens()->where('name', 'Laptop')->first()->abilities);
        $this->assertSame(['read', 'write'], $ann->tokens()->where('name', 'Server')->first()->abilities);

        $html = $this->actingAs($ann)->withSession(['foundation.access_token' => 'plain-123'])->get('/tokens-page')->getContent();
        $this->assertStringContainsString('plain-123', $html);
        $this->assertStringContainsString('Read and write', $html);
        $this->assertStringContainsString('Read only', $html);

        $token = $ann->tokens()->first();
        $this->actingAs($bob)->delete('/access-tokens/'.$token->id);
        $this->assertSame(2, $ann->tokens()->count(), 'someone else cannot revoke it');

        $this->actingAs($ann)->delete('/access-tokens/'.$token->id)->assertSessionHas('status', 'access-token-revoked');
        $this->assertSame(1, $ann->tokens()->count());
    }

    public function test_buttons_use_the_apps_own_button_components_when_it_has_them(): void
    {
        $this->assertStringContainsString('bg-gray-800', Blade::render('<x-foundation::button>Go</x-foundation::button>'));

        $dir = sys_get_temp_dir().'/foundation-views-'.uniqid();
        mkdir($dir.'/components', 0777, true);
        file_put_contents($dir.'/components/primary-button.blade.php', '<button {{ $attributes->merge([\'type\' => \'submit\', \'class\' => \'app-primary\']) }}>{{ $slot }}</button>');
        file_put_contents($dir.'/components/secondary-button.blade.php', '<button {{ $attributes->merge([\'type\' => \'button\', \'class\' => \'app-secondary\']) }}>{{ $slot }}</button>');
        app('view')->addLocation($dir);

        $primary = Blade::render('<x-foundation::button>Go</x-foundation::button>');
        $this->assertStringContainsString('app-primary', $primary);
        $this->assertStringContainsString('type="submit"', $primary);

        $secondary = Blade::render('<x-foundation::button variant="secondary" x-on:click="go()">Copy</x-foundation::button>');
        $this->assertStringContainsString('app-secondary', $secondary);
        $this->assertStringContainsString('x-on:click="go()"', $secondary);
        $this->assertStringNotContainsString('bg-gray-800', $secondary);
    }

    protected function defineRoutes($router): void
    {
        $router->get('/tokens-page', fn () => Blade::render('<x-foundation::access-tokens />'))->middleware('web');
        $router->get('/login', fn () => 'login')->name('login');
    }
}

class JoinTeam extends Model
{
    use HasJoinCode;

    protected $table = 'teams';

    public $timestamps = false;

    protected $guarded = [];
}

class TokenUser extends User
{
    use HasApiTokens;
}
