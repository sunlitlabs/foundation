<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Sunlit\Foundation\Extensions\Extension;
use Sunlit\Foundation\Extensions\ExtensionException;
use Sunlit\Foundation\Extensions\ExtensionHooks;
use Sunlit\Foundation\Extensions\ExtensionManager;
use Sunlit\Foundation\Extensions\HookRegistry;
use Sunlit\Foundation\Extensions\SettingDefinition;
use Sunlit\Foundation\Tenancy\Concerns\HasRolePermissions;
use Sunlit\Foundation\Tenancy\Concerns\HoldsRoles;
use Sunlit\Foundation\Tenancy\Concerns\ResolvesMemberPermissions;
use Sunlit\Foundation\Tenancy\PermissionRegistry;

class TenancyTest extends TestCase
{
    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        Schema::create('teams', fn (Blueprint $t) => $t->id());
        Schema::create('team_roles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id');
            $t->string('key');
            $t->json('permissions');
            $t->boolean('is_system')->default(true);
            $t->foreignId('parent_id')->nullable();
        });
        Schema::create('team_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id');
            $t->foreignId('user_id');
            $t->boolean('is_admin')->default(false);
        });
        Schema::create('team_member_role', function (Blueprint $t) {
            $t->foreignId('team_member_id');
            $t->foreignId('team_role_id');
        });
        Schema::create('team_extensions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id');
            $t->string('extension_key');
            $t->boolean('enabled')->default(true);
            $t->json('settings')->nullable();
            $t->timestamps();
        });
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app->singleton(PermissionRegistry::class);
        $app->singleton(HookRegistry::class);
        $app->singleton(TeamExtensions::class);
    }

    private function setUpTeam(): array
    {
        $registry = app(PermissionRegistry::class);
        $registry->registerRoleTemplate('member', 'Member', joinDefault: true);
        $registry->register('team.view', 'View', defaultRoles: ['member']);

        $manager = app(TeamExtensions::class);
        $manager->register(new Garden);
        $manager->register(new Orchard);

        $team = Team::query()->create();
        $role = $team->roles()->create(['key' => 'member', 'permissions' => $registry->coreDefaultsFor('member')]);
        $user = $this->makeUser();
        $member = TeamMember::query()->create(['team_id' => $team->id, 'user_id' => $user->id]);
        $member->roles()->attach($role);

        return [$manager, $team, $user, $role];
    }

    public function test_extension_permissions_are_granted_on_first_enable_and_only_apply_while_enabled(): void
    {
        [$manager, $team, $user, $role] = $this->setUpTeam();
        $registry = app(PermissionRegistry::class);

        $this->assertSame('garden', $registry->extensionOf('garden.plant'));
        $this->assertSame(['team.view'], $role->permissions);
        $this->assertFalse($team->allows($user, 'garden.plant'));

        $manager->enable($team, 'garden');

        $this->assertTrue($manager->isEnabled($team, 'garden'));
        $this->assertSame(['team.view', 'garden.plant'], $role->fresh()->permissions);
        $this->assertTrue($team->fresh()->allows($user, 'garden.plant'));
        $this->assertSame(1, Garden::$enabledCalls);

        $role->fresh()->update(['permissions' => ['team.view']]);
        $manager->disable($team, 'garden');
        $manager->enable($team, 'garden');

        $this->assertSame(['team.view'], $role->fresh()->permissions, 're-enabling keeps what admins set');
    }

    public function test_a_role_inherits_what_its_parents_grant_and_counts_as_them(): void
    {
        [, $team, $user] = $this->setUpTeam();

        $staff = $team->roles()->create(['key' => 'staff', 'permissions' => ['team.view', 'shifts.see']]);
        $sitter = $team->roles()->create(['key' => 'babysitter', 'permissions' => ['kids.see'], 'parent_id' => $staff->id]);
        $nanny = $team->roles()->create(['key' => 'nanny', 'permissions' => ['meals.plan'], 'parent_id' => $sitter->id]);

        $member = TeamMember::query()->create(['team_id' => $team->id, 'user_id' => $this->makeUser()->id]);
        $member->roles()->attach($nanny);
        $member->load('roles');

        $this->assertEqualsCanonicalizing(['meals.plan', 'kids.see', 'team.view', 'shifts.see'], $member->permissions());
        $this->assertTrue($member->hasPermission('shifts.see'));
        $this->assertFalse($staff->hasPermission('kids.see'), 'Parents do not gain what a child grants.');
        $this->assertTrue($member->hasRole('nanny'));
        $this->assertTrue($member->hasRole('babysitter'));
        $this->assertTrue($member->hasRole('staff'));
        $this->assertFalse($member->hasRole('manager'));
    }

    public function test_a_loop_in_the_role_chain_does_not_run_forever(): void
    {
        [, $team] = $this->setUpTeam();

        $a = $team->roles()->create(['key' => 'a', 'permissions' => ['x']]);
        $b = $team->roles()->create(['key' => 'b', 'permissions' => ['y'], 'parent_id' => $a->id]);
        $a->update(['parent_id' => $b->id]);

        $this->assertEqualsCanonicalizing(['x', 'y'], $a->fresh()->effectivePermissions());
    }
    public function test_dependencies_are_enforced_both_ways(): void
    {
        [$manager, $team] = $this->setUpTeam();

        try {
            $manager->enable($team, 'orchard');
            $this->fail('orchard needs garden');
        } catch (ExtensionException $e) {
            $this->assertSame('Extension [orchard] needs [garden] to be enabled first.', $e->getMessage());
        }

        $manager->enable($team, 'garden');
        $manager->enable($team, 'orchard');

        $this->expectException(ExtensionException::class);
        $manager->disable($team, 'garden');
    }

    public function test_hooks_only_run_where_the_extension_is_enabled(): void
    {
        [$manager, $team] = $this->setUpTeam();
        $hooks = app(HookRegistry::class);

        $this->assertSame([], $hooks->filter('nav', [], $team));
        $manager->enable($team, 'garden');
        $this->assertSame(['Garden'], $hooks->filter('nav', [], $team));
    }

    public function test_settings_have_defaults_are_cast_and_need_the_scope_permission(): void
    {
        [$manager, $team, $user, $role] = $this->setUpTeam();
        $manager->enable($team, 'garden');

        $this->assertSame(['beds' => 4, 'helpers' => []], $manager->settings($team, 'garden'));

        try {
            $manager->updateSettings($team, 'garden', ['beds' => '6'], $user);
            $this->fail('needs team.manage');
        } catch (ExtensionException $e) {
            $this->assertStringContainsString('not allowed', $e->getMessage());
        }

        $role->update(['permissions' => [...$role->permissions, 'team.manage']]);
        app(PermissionRegistry::class)->register('team.manage', 'Manage');
        $manager->updateSettings($team, 'garden', ['beds' => '6', 'helpers' => ['3', 3, '5']], $user->fresh());

        $this->assertSame(6, $manager->setting($team, 'garden', 'beds'));
        $this->assertSame([3, 5], $manager->setting($team, 'garden', 'helpers'));
    }

    public function test_admins_hold_everything_except_disabled_extension_permissions(): void
    {
        [$manager, $team, $user] = $this->setUpTeam();
        TeamMember::query()->where('user_id', $user->id)->update(['is_admin' => true]);

        $this->assertTrue($team->allows($user, 'anything.core'));
        $this->assertFalse($team->allows($user, 'garden.plant'));
        $this->assertFalse($team->allows(null, 'team.view'));
    }

    public function test_setting_definitions_take_a_subclass_default_scope_and_section(): void
    {
        $this->assertSame('manage', SettingDefinition::boolean('a', 'A')->scope);
        $this->assertSame(Scope::Play, PlaySetting::boolean('a', 'A')->scope);
        $this->assertSame(Scope::Admin, PlaySetting::text('a', 'A', scope: Scope::Admin)->scope);
        $this->assertSame('Look', PlaySetting::integer('a', 'A', section: 'Look')->section);
    }
}

enum Scope: string
{
    case Admin = 'admin';
    case Play = 'play';

    public function permission(): string
    {
        return 'team.'.$this->value;
    }
}

readonly class PlaySetting extends SettingDefinition
{
    protected static function defaultScope(): Scope
    {
        return Scope::Play;
    }
}

class Team extends Model
{
    use ResolvesMemberPermissions;

    public $timestamps = false;

    protected $guarded = [];

    public function roles(): HasMany
    {
        return $this->hasMany(TeamRole::class);
    }

    public function memberFor($user): ?TeamMember
    {
        return $user ? TeamMember::query()->where('team_id', $this->id)->where('user_id', $user->id)->first() : null;
    }

    protected function extensionManager(): ExtensionManager
    {
        return app(TeamExtensions::class);
    }
}

class TeamRole extends Model
{
    use HasRolePermissions;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['permissions' => 'array', 'is_system' => 'boolean'];

    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }
}

class TeamMember extends Model
{
    use HoldsRoles;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['is_admin' => 'boolean'];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(TeamRole::class, 'team_member_role');
    }
}

class TeamExtension extends Model
{
    protected $table = 'team_extensions';

    protected $fillable = ['team_id', 'extension_key', 'enabled', 'settings'];

    protected $casts = ['enabled' => 'boolean', 'settings' => 'array'];
}

class TeamExtensions extends ExtensionManager
{
    protected string $model = TeamExtension::class;

    protected string $tenantColumn = 'team_id';
}

class Garden extends Extension
{
    public static int $enabledCalls = 0;

    public function key(): string
    {
        return 'garden';
    }

    public function name(): string
    {
        return 'Garden';
    }

    public function permissions(PermissionRegistry $registry): void
    {
        $registry->register('garden.plant', 'Plant', defaultRoles: ['member']);
    }

    public function settings(): array
    {
        return [
            SettingDefinition::integer('beds', 'Beds', 4, scope: 'team.manage'),
            SettingDefinition::members('helpers', 'Helpers', scope: 'team.manage'),
        ];
    }

    public function hooks(ExtensionHooks $hooks): void
    {
        $hooks->on('nav', fn (array $items) => [...$items, 'Garden']);
    }

    public function enabled(Team $team): void
    {
        self::$enabledCalls++;
    }
}

class Orchard extends Extension
{
    public function key(): string
    {
        return 'orchard';
    }

    public function name(): string
    {
        return 'Orchard';
    }

    public function dependencies(): array
    {
        return ['garden'];
    }
}
