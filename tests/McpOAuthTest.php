<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Mcp\Server\Tool;
use Laravel\Passport\Passport;
use Laravel\Passport\PassportServiceProvider;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\SanctumServiceProvider;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Doctor\Result;
use Sunlit\Foundation\Foundation;
use Sunlit\Foundation\FoundationServiceProvider;
use Sunlit\Foundation\Mcp\McpKeys;
use Sunlit\Foundation\Mcp\McpOAuth;
use Sunlit\Foundation\Mcp\McpSettings;

class McpOAuthTest extends TestCase
{
    private const APP_URL = 'https://haven.example.test';

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    private static ?array $keys = null;

    protected function getPackageProviders($app): array
    {
        return [FoundationServiceProvider::class, PassportServiceProvider::class, McpServiceProvider::class, SanctumServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        if (self::$keys === null) {
            // phpseclib (a Passport dependency) works where openssl has no config file, e.g. Windows.
            $key = \phpseclib4\Crypt\RSA::createKey(2048);
            self::$keys = [(string) $key, (string) $key->getPublicKey()];
        }

        $app['config']->set('app.url', self::APP_URL);
        $app['config']->set('auth.providers.users.model', McpUser::class);
        // Most tests cover personal access; the switches have their own tests below.
        $app['config']->set('foundation.mcp.defaults.personal', true);
        $app['config']->set('foundation.mcp.system_tools', [WhoAmITool::class]);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('passport.private_key', self::$keys[0]);
        $app['config']->set('passport.public_key', self::$keys[1]);
    }

    protected function defineRoutes($router): void
    {
        Foundation::mcp('/mcp', WhoAmIServer::class);
        $router->get('/login', fn () => 'login')->middleware('web')->name('login');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        foreach (glob(__DIR__.'/../vendor/laravel/passport/database/migrations/*.php') as $migration) {
            (require $migration)->up();
        }
        foreach (glob(__DIR__.'/../vendor/laravel/sanctum/database/migrations/*.php') as $migration) {
            (require $migration)->up();
        }
    }

    private function user(array $attributes = []): McpUser
    {
        return McpUser::query()->create($attributes + ['name' => 'Ann', 'email' => uniqid().'@example.test', 'password' => 'x']);
    }

    private function register(string $redirect = self::REDIRECT): string
    {
        return $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$redirect]])
            ->assertCreated()
            ->json('client_id');
    }

    /** Runs the browser half of the flow as $user and returns the token response. */
    private function authorize(McpUser $user, string $clientId): array
    {
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT,
            'response_type' => 'code',
            'state' => 'xyz',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]))->assertOk()->assertSee('Authorize Claude to access your account?');

        $redirect = $this->actingAs($user)->post('/oauth/authorize', [
            'state' => 'xyz',
            'client_id' => $clientId,
            'auth_token' => session('authToken'),
        ])->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith(self::REDIRECT.'?', $redirect);
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $query);
        $this->assertSame('xyz', $query['state']);

        return $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT,
            'code_verifier' => $verifier,
            'code' => $query['code'],
        ])->assertOk()->json();
    }

    private function callMcp(string $token, string $path = '/mcp'): \Illuminate\Testing\TestResponse
    {
        return $this->withToken($token)->postJson($path, [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'who-am-i-tool', 'arguments' => []],
        ]);
    }

    public function test_discovery_documents_use_app_url_even_behind_a_plain_http_proxy(): void
    {
        $this->get('http://10.0.0.5/.well-known/oauth-protected-resource/mcp')
            ->assertOk()
            ->assertJson([
                'resource' => self::APP_URL.'/mcp',
                'authorization_servers' => [self::APP_URL],
                'scopes_supported' => [McpOAuth::SCOPE],
            ]);

        $this->get('http://10.0.0.5/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJson([
                'issuer' => self::APP_URL,
                'authorization_endpoint' => self::APP_URL.'/oauth/authorize',
                'token_endpoint' => self::APP_URL.'/oauth/token',
                'registration_endpoint' => self::APP_URL.'/oauth/register',
                'code_challenge_methods_supported' => ['S256'],
                'grant_types_supported' => ['authorization_code', 'refresh_token'],
            ]);
    }

    public function test_an_unauthenticated_mcp_call_points_at_the_resource_metadata(): void
    {
        $this->postJson('http://10.0.0.5/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.self::APP_URL.'/.well-known/oauth-protected-resource/mcp"');
    }

    public function test_dynamic_registration_accepts_https_and_loopback_only(): void
    {
        $response = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])->assertCreated();
        $this->assertSame('none', $response->json('token_endpoint_auth_method'));
        $this->assertSame(McpOAuth::SCOPE, $response->json('scope'));

        $this->postJson('/oauth/register', ['redirect_uris' => ['http://127.0.0.1:33418/callback']])->assertCreated();

        foreach (['http://claude.example.test/cb', 'myapp://callback', 'https://user:pw@claude.ai/cb', 'javascript:alert(1)'] as $bad) {
            $this->postJson('/oauth/register', ['redirect_uris' => [$bad]])
                ->assertStatus(400)
                ->assertJson(['error' => 'invalid_redirect_uri']);
        }

        config(['foundation.mcp.redirect_hosts' => ['claude.ai']]);
        $this->postJson('/oauth/register', ['redirect_uris' => ['https://evil.example.test/cb']])->assertStatus(400);
        $this->postJson('/oauth/register', ['redirect_uris' => [self::REDIRECT]])->assertCreated();
    }

    public function test_registration_is_rate_limited(): void
    {
        config(['foundation.mcp.throttle.register' => 2]);

        $this->postJson('/oauth/register', ['redirect_uris' => [self::REDIRECT]])->assertCreated();
        $this->postJson('/oauth/register', ['redirect_uris' => [self::REDIRECT]])->assertCreated();
        $this->postJson('/oauth/register', ['redirect_uris' => [self::REDIRECT]])->assertStatus(429);
    }

    public function test_authorization_requires_pkce_with_s256(): void
    {
        $user = $this->user();
        $clientId = $this->register();
        $query = ['client_id' => $clientId, 'redirect_uri' => self::REDIRECT, 'response_type' => 'code', 'state' => 's'];

        $this->actingAs($user)->get('/oauth/authorize?'.http_build_query($query))->assertStatus(400);
        $this->actingAs($user)->get('/oauth/authorize?'.http_build_query($query + ['code_challenge' => 'abc', 'code_challenge_method' => 'plain']))->assertStatus(400);
    }

    public function test_a_guest_is_sent_to_the_app_login_first(): void
    {
        $clientId = $this->register();

        $this->get('/oauth/authorize?'.http_build_query([
            'client_id' => $clientId, 'redirect_uri' => self::REDIRECT, 'response_type' => 'code',
            'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256',
        ]))->assertRedirect(self::APP_URL.'/login');
    }

    public function test_the_code_flow_issues_short_lived_tokens_that_call_the_mcp_server(): void
    {
        $user = $this->user(['email' => 'ann@example.test']);
        $tokens = $this->authorize($user, $this->register());

        $this->assertSame('Bearer', $tokens['token_type']);
        $this->assertLessThanOrEqual(3600, $tokens['expires_in']);
        $this->assertNotEmpty($tokens['refresh_token']);

        $this->app['auth']->forgetGuards();
        $this->callMcp($tokens['access_token'])->assertOk()->assertSee('ann@example.test');

        $refreshed = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens['refresh_token'],
            'client_id' => Passport::token()->newQuery()->value('client_id'),
        ])->assertOk()->json();
        $this->assertNotSame($tokens['refresh_token'], $refreshed['refresh_token'], 'refresh tokens rotate');
    }

    public function test_sanctum_personal_access_tokens_still_work(): void
    {
        $user = $this->user(['email' => 'pat@example.test']);
        $token = $user->createToken('Claude Code')->plainTextToken;

        $this->callMcp($token)->assertOk()->assertSee('pat@example.test');
        $this->app['auth']->forgetGuards();
        $this->callMcp('not-a-token')->assertUnauthorized();
    }

    public function test_an_app_can_serve_its_own_system_server(): void
    {
        $this->assertSame(\Sunlit\Foundation\Mcp\SystemServer::class, config('foundation.mcp.system_server') ?: \Sunlit\Foundation\Mcp\SystemServer::class);

        // The route is registered while booting, so register it again the way the package does.
        config(['foundation.mcp.system_server' => TrimmedSystemServer::class, 'foundation.mcp.system_path' => 'mcp/trimmed']);
        $provider = $this->app->getProvider(\Sunlit\Foundation\FoundationServiceProvider::class);
        (new \ReflectionMethod($provider, 'registerSystemMcp'))->invoke($provider);

        $boss = $this->user(['email' => 'boss@example.test', 'is_admin' => true]);
        $names = collect($this->withToken($boss->createToken('a', ['read', 'system'])->plainTextToken)
            ->postJson('/mcp/trimmed', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => ['per_page' => 50]])
            ->assertOk()->json('result.tools'))->pluck('name');

        $this->assertContains('get_system_status', $names);
        $this->assertNotContains('list_people', $names);
    }

    public function test_the_system_address_is_for_system_admins_with_a_system_token(): void
    {
        $ann = $this->user(['email' => 'ann@example.test']);
        $boss = $this->user(['email' => 'boss@example.test', 'is_admin' => true]);

        $this->callMcp($ann->createToken('x', ['read', 'system'])->plainTextToken, '/mcp/system')->assertForbidden()->assertJson(['error' => 'access_denied']);
        $this->app['auth']->forgetGuards();
        $this->callMcp($boss->createToken('everyday', ['read', 'write'])->plainTextToken, '/mcp/system')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->callMcp($boss->createToken('admin', ['read', 'system'])->plainTextToken, '/mcp/system')->assertOk()->assertSee('boss@example.test');

        // Signing in (OAuth) as a system admin reaches it too. (The calls above left the token guard as default.)
        $this->app['auth']->shouldUse('web');
        $tokens = $this->authorize($boss, $this->register());
        $this->app['auth']->forgetGuards();
        $this->callMcp($tokens['access_token'], '/mcp/system')->assertOk();
    }

    public function test_the_system_server_offers_the_admin_tools_to_system_admins(): void
    {
        $boss = $this->user(['email' => 'boss@example.test', 'is_admin' => true]);

        $names = collect($this->withToken($boss->createToken('a', ['read', 'write', 'system'])->plainTextToken)
            ->postJson('/mcp/system', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => ['per_page' => 50]])
            ->assertOk()->json('result.tools'))->pluck('name');

        foreach (['get_system_status', 'get_site_settings', 'update_site_settings', 'list_people', 'approve_person', 'who-am-i-tool'] as $tool) {
            $this->assertContains($tool, $names);
        }

        $personal = collect($this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])->assertOk()->json('result.tools'))->pluck('name');
        $this->assertSame(['who-am-i-tool'], $personal->all());
    }

    public function test_the_switches_turn_each_address_on_and_off(): void
    {
        $ann = $this->user();
        $boss = $this->user(['is_admin' => true]);
        $annToken = $ann->createToken('x')->plainTextToken;
        $bossToken = $boss->createToken('x', ['read', 'system'])->plainTextToken;

        McpSettings::set(McpSettings::PERSONAL, false);
        $this->callMcp($annToken)->assertNotFound();
        $this->assertFalse(McpOAuth::allows($ann));
        $this->app['auth']->forgetGuards();
        $this->callMcp($bossToken, '/mcp/system')->assertOk();

        McpSettings::set(McpSettings::PERSONAL, true);
        McpSettings::set(McpSettings::SYSTEM, false);
        $this->app['auth']->forgetGuards();
        $this->callMcp($bossToken, '/mcp/system')->assertNotFound();
        $this->callMcp($annToken)->assertOk();
    }

    public function test_with_sign_in_off_the_oauth_routes_disappear_but_tokens_work(): void
    {
        $ann = $this->user();
        McpSettings::set(McpSettings::OAUTH, false);

        $this->get('/.well-known/oauth-authorization-server')->assertNotFound();
        $this->get('/.well-known/oauth-protected-resource/mcp')->assertNotFound();
        $this->postJson('/oauth/register', ['redirect_uris' => [self::REDIRECT]])->assertNotFound();
        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token'])->assertNotFound();
        $this->actingAs($ann)->get('/oauth/authorize')->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->callMcp($ann->createToken('x')->plainTextToken)->assertOk();
    }

    public function test_sign_in_keys_are_made_and_kept_when_there_are_none(): void
    {
        config(['passport.private_key' => null, 'passport.public_key' => null]);
        if (McpKeys::provided()) {
            $this->markTestSkipped('this testbench has key files in storage');
        }

        McpKeys::ensure();
        $first = config('passport.private_key');
        $this->assertStringContainsString('PRIVATE KEY', $first);
        $this->assertStringNotContainsString('PRIVATE KEY', (string) DB::table('settings')->where('key', 'foundation.mcp.keys')->value('value'), 'stored encrypted');

        config(['passport.private_key' => null, 'passport.public_key' => null]);
        McpKeys::ensure();
        $this->assertSame($first, config('passport.private_key'));
    }

    public function test_a_person_who_may_not_connect_cannot_authorize_an_ai_app(): void
    {
        McpSettings::set(McpSettings::PERSONAL, false);
        $ann = $this->user();

        $this->actingAs($ann)->get('/oauth/authorize?'.http_build_query([
            'client_id' => $this->register(), 'redirect_uri' => self::REDIRECT, 'response_type' => 'code', 'state' => 'x',
            'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256',
        ]))->assertForbidden()->assertSee('Ask a system admin');
    }

    public function test_the_ai_access_page_shows_addresses_and_saves_the_switches(): void
    {
        $ann = $this->user();
        $boss = $this->user(['is_admin' => true]);

        $this->actingAs($ann)->get('/admin/system/ai')->assertNotFound();
        $this->actingAs($boss)->get('/admin/system')->assertSee('AI access')->assertSee(url('/admin/system/ai'), false);

        $this->actingAs($boss)->withSession(['foundation.access_token' => '1|plain-abc'])->get('/admin/system/ai')
            ->assertOk()
            ->assertSee(self::APP_URL.'/mcp/system')
            ->assertSee('Add custom connector')
            ->assertSee('claude mcp add --transport http', false)
            ->assertSee('Bearer 1|plain-abc', false)
            ->assertSee('Your tokens')
            ->assertSee('System access')
            ->assertSee('Connected apps');

        $this->actingAs($boss)->post('/admin/system/ai', ['system' => '1'])->assertRedirect('/admin/system/ai');
        $this->assertFalse(McpSettings::on(McpSettings::PERSONAL));
        $this->assertTrue(McpSettings::on(McpSettings::SYSTEM));
        $this->assertFalse(McpSettings::on(McpSettings::OAUTH));
        $this->actingAs($boss)->get('/admin/system/ai')->assertOk()->assertSee('Needs OAuth');

        $this->actingAs($ann)->post('/admin/system/ai', ['personal' => '1'])->assertNotFound();
        $this->assertFalse(McpSettings::on(McpSettings::PERSONAL));
    }

    public function test_a_token_gets_system_access_only_when_asked_for(): void
    {
        $boss = $this->user(['is_admin' => true]);
        $ann = $this->user();

        $this->actingAs($boss)->post('/access-tokens', ['token_name' => 'everyday']);
        $this->actingAs($boss)->post('/access-tokens', ['token_name' => 'admin', 'can_system' => '1']);
        $this->actingAs($ann)->post('/access-tokens', ['token_name' => 'sneaky', 'can_system' => '1']);

        $this->assertSame(['read'], $boss->tokens()->where('name', 'everyday')->first()->abilities);
        $this->assertSame(['read', 'system'], $boss->tokens()->where('name', 'admin')->first()->abilities);
        $this->assertSame(['read'], $ann->tokens()->first()->abilities);
    }

    public function test_an_oauth_token_without_the_mcp_scope_is_refused(): void
    {
        $user = $this->user();
        Passport::actingAs($user, ['other'], McpOAuth::guard());

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertForbidden();
    }

    public function test_token_can_reads_oauth_scope_sanctum_abilities_and_sessions(): void
    {
        $session = $this->user();
        $this->assertTrue(McpOAuth::tokenCan($session, 'write'));

        $oauth = $this->user();
        $oauth->withAccessToken(new \Laravel\Passport\AccessToken(['oauth_scopes' => [McpOAuth::SCOPE]]));
        $this->assertTrue(McpOAuth::tokenCan($oauth, 'write'));
        $oauth->withAccessToken(new \Laravel\Passport\AccessToken(['oauth_scopes' => ['other']]));
        $this->assertFalse(McpOAuth::tokenCan($oauth, 'write'));

        $pat = $this->user();
        $pat->withAccessToken($pat->createToken('read only', ['read'])->accessToken);
        $this->assertTrue(McpOAuth::tokenCan($pat, 'read'));
        $this->assertFalse(McpOAuth::tokenCan($pat, 'write'));
    }

    public function test_users_see_and_revoke_their_connections_and_admins_see_everyone(): void
    {
        $ann = $this->user(['email' => 'ann@example.test']);
        $clientId = $this->register();
        $tokens = $this->authorize($ann, $clientId);

        $this->assertCount(1, McpOAuth::connections($ann->id));

        $this->actingAs($ann)->get('/connected-apps')->assertOk()->assertSee('Claude')->assertSee('Disconnect');

        $admin = $this->user(['is_admin' => true]);
        $this->actingAs($ann)->get('/admin/connected-apps')->assertNotFound();
        $this->actingAs($admin)->get('/admin/connected-apps')->assertOk()->assertSee('<h1', false)->assertSee('ann@example.test')->assertSee('Claude');

        $this->actingAs($ann)->delete('/connected-apps/'.$clientId)->assertRedirect();
        $this->assertCount(0, McpOAuth::connections($ann->id));

        $this->app['auth']->forgetGuards();
        $this->callMcp($tokens['access_token'])->assertUnauthorized();
        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])->assertStatus(400);
    }

    public function test_the_connected_apps_panel_matches_the_other_profile_panels(): void
    {
        $ann = $this->user();
        $this->authorize($ann, $this->register());

        $html = $this->actingAs($ann)->blade('<x-foundation::connected-apps />');

        $html->assertSee('<h2 class="text-base font-semibold text-gray-900">', false)
            ->assertSee('data-foundation-confirm="Disconnect Claude?"', false)
            ->assertSee('class="min-h-11 shrink-0 px-2 text-sm', false)
            ->assertSee('foundation/actions.js', false)
            ->assertDontSee('text-xs', false)
            ->assertDontSee('text-gray-500', false);
    }

    public function test_an_admin_can_block_a_client(): void
    {
        $ann = $this->user();
        $clientId = $this->register();
        $this->authorize($ann, $clientId);

        $this->actingAs($this->user(['is_admin' => true]))->delete('/admin/connected-apps/'.$clientId)->assertRedirect();

        $this->assertCount(0, McpOAuth::connections());
        $this->assertTrue((bool) Passport::client()->newQuery()->find($clientId)->revoked);
    }

    public function test_the_admin_screen_asks_before_disconnecting_or_blocking(): void
    {
        $ann = $this->user(['name' => 'Ann']);
        $this->authorize($ann, $this->register());

        $html = $this->actingAs($this->user(['is_admin' => true]))->get('/admin/connected-apps')->assertOk()->getContent();
        $main = strstr(strstr($html, '<main'), '</main>', true);

        $this->assertStringContainsString('data-foundation-confirm="Disconnect Claude for Ann?', $main);
        $this->assertStringContainsString('data-foundation-confirm="Block Claude for everyone?', $main);
        $this->assertStringContainsString('src="/foundation/actions.js', $main);
        $this->assertSame(2, preg_match_all('/<button type="submit" class="[^"]*\bmin-h-11\b[^"]*\bmin-w-11\b/', $main));
        $this->assertSame(2, preg_match_all('/<h2 class="text-base font-semibold text-gray-900"/', $main));
        $this->assertDoesNotMatchRegularExpression('/\b(text-lg|text-xs|text-gray-500)\b/', $main);
    }

    public function test_doctor_flags_a_setup_that_claude_cannot_use(): void
    {
        $this->assertSame(Result::OK, app(Doctor::class)->run()['MCP OAuth']->status);

        config(['app.url' => 'http://haven.example.test']);
        $this->app->detectEnvironment(fn () => 'production');
        $result = app(Doctor::class)->run()['MCP OAuth'];

        $this->assertSame(Result::FAIL, $result->status);
        $this->assertStringContainsString('not https', $result->message);
    }
}

class McpUser extends User
{
    use HasApiTokens;
}

class WhoAmIServer extends Server
{
    protected string $name = 'Test';

    protected array $tools = [WhoAmITool::class];
}

class WhoAmITool extends Tool
{
    protected string $description = 'Who is calling.';

    public function handle(Request $request): Response
    {
        return Response::text((string) $request->user()?->email);
    }
}

class TrimmedSystemServer extends \Sunlit\Foundation\Mcp\SystemServer
{
    protected function boot(): void
    {
        parent::boot();

        $this->tools = array_values(array_diff($this->tools, [\Sunlit\Foundation\Mcp\Tools\ListPeople::class]));
    }
}
