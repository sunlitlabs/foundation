<?php

namespace Sunlit\Foundation\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Sunlit\Foundation\Admin\Models\CustomRole;
use Sunlit\Foundation\Admin\Models\RoleAssignment;

/**
 * Levels of admin (foundation.admin.roles.enabled).
 *
 * Roles are defined in code, so an app adds, renames or removes one in a service provider, and
 * admins can create more on the Roles page. They form a tree: a role "reports to" the one above it,
 * holds everything the roles beneath it hold, and may manage (assign and remove) the roles beneath
 * it, never its own level or above. Out of the box:
 *
 *   System Admin  everything, including roles and MCP
 *     Admin       most things; not roles or MCP
 *       Support   read, reply to and close support tickets
 *
 * What a role may do is a list of abilities such as "tickets.reply". "*" is all of them, and
 * "tickets.*" is everything under tickets. Check one with can(), `@can('admin:tickets.reply')`
 * or the "ability:tickets.reply" route middleware.
 *
 * With roles off (the default) there is one level: whoever Admins says is a system admin can do
 * everything, exactly as before.
 */
class AdminRoles
{
    public const SYSTEM_ADMIN = 'system_admin';

    public const ADMIN = 'admin';

    public const SUPPORT = 'support';

    /** Deepest chain followed when walking the tree, so a mistaken loop can't hang a request. */
    private const DEPTH = 10;

    /** @var array<string, AdminRole> */
    private array $defined = [];

    /** @var array<string, array{label: string, group: string}> */
    private array $abilities = [];

    public function __construct()
    {
        $this->registerDefaults();
    }

    /** Whether admin levels are on and their tables exist. Off means one level: system admins. */
    public function enabled(): bool
    {
        return $this->state()->enabled ??= (bool) config('foundation.admin.roles.enabled', false)
            && Schema::hasTable('foundation_admin_role_user');
    }

    /**
     * Define a role, or replace one of the same key. $reportsTo is the role above it.
     *
     * @param  list<string>  $abilities
     */
    public function define(string $key, string $label, array $abilities = [], ?string $reportsTo = null, ?string $description = null): void
    {
        $this->defined[$key] = new AdminRole($key, $label, array_values($abilities), $reportsTo, $description);
        $this->flush();
    }

    /** Remove a role defined in code (a default the app does not want). */
    public function forget(string $key): void
    {
        unset($this->defined[$key]);
        $this->flush();
    }

    /** Name an ability, so the Roles page can list it. Roles may use abilities that were never named. */
    public function ability(string $key, string $label, string $group = 'Other'): void
    {
        $this->abilities[$key] = ['label' => $label, 'group' => $group];
    }

    /**
     * Every named ability, by group, for the Roles page.
     *
     * @return array<string, array<string, string>>
     */
    public function catalog(): array
    {
        $groups = [];
        foreach ($this->abilities as $key => $info) {
            $groups[$info['group']][$key] = $info['label'];
        }

        ksort($groups);

        return $groups;
    }

    public function abilityLabel(string $key): string
    {
        return __($key === '*' ? 'Everything' : ($this->abilities[$key]['label'] ?? $key));
    }

    /** @return array<string, AdminRole> every role, from code and from the Roles page, by key */
    public function all(): array
    {
        if ($this->state()->all !== null) {
            return $this->state()->all;
        }

        $roles = $this->defined;

        if ($this->enabled() && Schema::hasTable('foundation_admin_roles')) {
            foreach (CustomRole::query()->orderBy('id')->get() as $row) {
                if (isset($this->defined[$row->key])) {
                    // The edits to a role from code, or its removal. System Admin can't be removed.
                    if ($row->removed && $row->key !== self::SYSTEM_ADMIN) {
                        unset($roles[$row->key]);
                    } elseif (! $row->removed) {
                        $roles[$row->key] = $this->edited($row);
                    }

                    continue;
                }

                $roles[$row->key] ??= new AdminRole($row->key, $row->label, array_values((array) $row->abilities), $row->reports_to, $row->description, custom: true);
            }
        }

        return $this->state()->all = $roles;
    }

    public function get(string $key): ?AdminRole
    {
        return $this->all()[$key] ?? null;
    }

    /** @return list<AdminRole> the roles that report straight to this one */
    public function children(string $key): array
    {
        return array_values(array_filter($this->all(), fn (AdminRole $role) => $role->reportsTo === $key));
    }

    /** @return array<string, AdminRole> everything beneath a role, at any depth */
    public function descendants(string $key): array
    {
        $found = [];
        $queue = [[$key, 0]];

        while ($queue !== []) {
            [$current, $depth] = array_shift($queue);

            if ($depth >= self::DEPTH) {
                continue;
            }

            foreach ($this->children($current) as $child) {
                if ($child->key === $key || isset($found[$child->key])) {
                    continue;
                }

                $found[$child->key] = $child;
                $queue[] = [$child->key, $depth + 1];
            }
        }

        return $found;
    }

    /**
     * Roles in tree order (each under the one it reports to) with their depth, for lists.
     *
     * @return list<array{role: AdminRole, depth: int}>
     */
    public function tree(): array
    {
        $all = $this->all();
        $out = [];
        $seen = [];

        $walk = function (?string $parent, int $depth) use (&$walk, &$out, &$seen, $all): void {
            if ($depth > self::DEPTH) {
                return;
            }

            foreach ($all as $role) {
                if ($role->reportsTo === $parent && ! isset($seen[$role->key])) {
                    $seen[$role->key] = true;
                    $out[] = ['role' => $role, 'depth' => $depth];
                    $walk($role->key, $depth + 1);
                }
            }
        };

        $walk(null, 0);

        // A role reporting to something that no longer exists is shown as a top level one, not lost.
        foreach ($all as $role) {
            if (! isset($seen[$role->key])) {
                $seen[$role->key] = true;
                $out[] = ['role' => $role, 'depth' => 0];
                $walk($role->key, 1);
            }
        }

        return $out;
    }

    /**
     * What a role grants: its own abilities and those of everything beneath it.
     *
     * @return list<string>
     */
    public function effectiveAbilities(string $key): array
    {
        $role = $this->get($key);

        if ($role === null) {
            return [];
        }

        $granted = $role->abilities;
        foreach ($this->descendants($key) as $below) {
            $granted = array_merge($granted, $below->abilities);
        }

        return array_values(array_unique($granted));
    }

    /**
     * The keys of the roles this user holds. Whoever Admins calls a system admin holds System Admin.
     *
     * @return list<string>
     */
    public function rolesFor(?object $user): array
    {
        if ($user === null) {
            return [];
        }

        $isAdmin = app(Admins::class)->check($user);
        $id = ($user instanceof Model ? $user::class.':'.$user->getKey() : spl_object_id($user).':').':'.(int) $isAdmin;

        if (isset($this->state()->held[$id])) {
            return $this->state()->held[$id];
        }

        $keys = $isAdmin ? [self::SYSTEM_ADMIN] : [];

        if ($this->enabled() && $user instanceof Model) {
            $assigned = RoleAssignment::query()->where('user_id', (string) $user->getKey())->pluck('role')->all();
            $keys = array_merge($keys, array_filter($assigned, fn (string $role) => $this->get($role) !== null));
        }

        return $this->state()->held[$id] = array_values(array_unique($keys));
    }

    public function holds(?object $user, string $role): bool
    {
        return in_array($role, $this->rolesFor($user), true);
    }

    /**
     * Whether this user may do something. "panel" means any role at all (the right to open the Admin area).
     */
    public function can(?object $user, string $ability): bool
    {
        if ($user === null) {
            return false;
        }

        $roles = $this->rolesFor($user);

        if ($roles === []) {
            return false;
        }

        // One level: a system admin can do everything.
        if (! $this->enabled()) {
            return true;
        }

        if ($ability === 'panel') {
            return true;
        }

        $granted = [];
        foreach ($roles as $role) {
            $granted = array_merge($granted, $this->effectiveAbilities($role));
        }

        foreach ($granted as $pattern) {
            if (self::matches($pattern, $ability)) {
                return true;
            }
        }

        return false;
    }

    public static function matches(string $pattern, string $ability): bool
    {
        return $pattern === '*'
            || $pattern === $ability
            || (str_ends_with($pattern, '.*') && str_starts_with($ability, substr($pattern, 0, -1)));
    }

    /** Whether the user holds the top level, which only Admins::grant() and revoke() change. */
    public function isSystemAdmin(?object $user): bool
    {
        return $this->holds($user, self::SYSTEM_ADMIN);
    }

    /**
     * The roles this user may give and take away: those beneath their own, never their own level
     * or above, and only with the roles.assign ability.
     *
     * @return array<string, AdminRole>
     */
    public function manageable(?object $actor): array
    {
        if ($actor === null || ! $this->enabled() || ! $this->can($actor, 'roles.assign')) {
            return [];
        }

        $mine = $this->rolesFor($actor);
        $below = [];

        foreach ($mine as $role) {
            $below += $this->descendants($role);
        }

        foreach ($mine as $role) {
            unset($below[$role]);
        }

        unset($below[self::SYSTEM_ADMIN]);

        return $below;
    }

    /**
     * Give someone a role. The actor must be allowed to manage it, and never changes their own.
     *
     * @throws CannotChangeAdmin
     */
    public function assign(Model $user, string $role, ?object $actor = null): void
    {
        $this->guard($user, $role, $actor);

        RoleAssignment::query()->firstOrCreate(
            ['user_id' => (string) $user->getKey(), 'role' => $role],
            ['assigned_by' => $actor instanceof Model ? (string) $actor->getKey() : null],
        );

        $this->flush();
    }

    /**
     * Take a role away.
     *
     * @throws CannotChangeAdmin
     */
    public function unassign(Model $user, string $role, ?object $actor = null): void
    {
        $this->guard($user, $role, $actor);

        RoleAssignment::query()->where('user_id', (string) $user->getKey())->where('role', $role)->delete();

        $this->flush();
    }

    /**
     * Make the roles this actor may manage match $wanted, leaving every other role alone.
     *
     * @param  list<string>  $wanted
     * @return array{added: list<string>, removed: list<string>}
     *
     * @throws CannotChangeAdmin
     */
    public function syncManageable(Model $user, array $wanted, object $actor): array
    {
        $manageable = $this->manageable($actor);
        $has = RoleAssignment::query()->where('user_id', (string) $user->getKey())->pluck('role')->all();
        $added = [];
        $removed = [];

        foreach (array_keys($manageable) as $role) {
            if (in_array($role, $wanted, true) && ! in_array($role, $has, true)) {
                $this->assign($user, $role, $actor);
                $added[] = $role;
            } elseif (! in_array($role, $wanted, true) && in_array($role, $has, true)) {
                $this->unassign($user, $role, $actor);
                $removed[] = $role;
            }
        }

        return ['added' => $added, 'removed' => $removed];
    }

    /** @return list<string> the role keys saved for a user (not the system admin flag) */
    public function assignedTo(Model $user): array
    {
        return RoleAssignment::query()->where('user_id', (string) $user->getKey())->pluck('role')->all();
    }

    /**
     * Create a role, or change one from the Roles page: one an admin made, or one from code (the
     * change is kept beside it and Reset puts the default back). System Admin keeps every ability
     * and stays at the top, so the install can never be locked out of its own roles.
     *
     * @param  array{label: string, description?: ?string, reports_to?: ?string, abilities?: list<string>}  $data
     *
     * @throws CannotChangeAdmin
     */
    public function saveCustom(array $data, ?string $key = null): AdminRole
    {
        if (! $this->enabled()) {
            throw new CannotChangeAdmin(__('Admin levels are not turned on.'));
        }

        $locked = $key === self::SYSTEM_ADMIN;
        $reportsTo = filled($data['reports_to'] ?? null) ? (string) $data['reports_to'] : null;

        if ($locked) {
            $reportsTo = null;
        }

        if ($reportsTo !== null && $this->get($reportsTo) === null) {
            throw new CannotChangeAdmin(__('That role does not exist.'));
        }

        if ($key !== null) {
            $row = CustomRole::query()->where('key', $key)->first();

            if ($row === null && ! isset($this->defined[$key])) {
                throw new CannotChangeAdmin(__('That role does not exist.'));
            }

            $row ??= new CustomRole(['key' => $key]);

            if ($reportsTo === $key || ($reportsTo !== null && isset($this->descendants($key)[$reportsTo]))) {
                throw new CannotChangeAdmin(__('A role cannot report to itself or to a role beneath it.'));
            }
        } else {
            $row = new CustomRole(['key' => $this->freshKey((string) $data['label'])]);
        }

        $abilities = $locked ? ['*'] : array_values(array_unique(array_filter(
            (array) ($data['abilities'] ?? []),
            fn ($ability) => is_string($ability) && $ability !== '*' && isset($this->abilities[$ability]),
        )));

        $row->fill([
            'label' => trim((string) $data['label']),
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'reports_to' => $reportsTo,
            'abilities' => $abilities,
        ] + (Schema::hasColumn('foundation_admin_roles', 'removed') ? ['removed' => false] : []))->save();

        $this->flush();

        return $this->get($row->key);
    }

    /**
     * Delete a role you made, or remove one from code (Restore brings it back). Nobody may hold it
     * and no role may report to it. System Admin stays.
     *
     * @throws CannotChangeAdmin
     */
    public function deleteCustom(string $key): void
    {
        if ($key === self::SYSTEM_ADMIN) {
            throw new CannotChangeAdmin(__('System Admin cannot be removed.'));
        }

        $row = CustomRole::query()->where('key', $key)->first();
        $fromCode = isset($this->defined[$key]);

        if ($row === null && ! $fromCode) {
            throw new CannotChangeAdmin(__('That role does not exist.'));
        }

        if ($this->children($key) !== []) {
            throw new CannotChangeAdmin(__('Move the roles that report to it first.'));
        }

        if (RoleAssignment::query()->where('role', $key)->exists()) {
            throw new CannotChangeAdmin(__('Someone still holds it. Take it away from them first.'));
        }

        if ($fromCode) {
            if (! Schema::hasColumn('foundation_admin_roles', 'removed')) {
                throw new CannotChangeAdmin(__('Run php artisan migrate first, then try again.'));
            }

            $role = $this->get($key);
            ($row ?? new CustomRole(['key' => $key, 'label' => $role->label]))->fill(['removed' => true])->save();
        } else {
            $row->delete();
        }

        $this->flush();
    }

    /** Put a role from code back as the app defined it, or bring back one that was removed. */
    public function reset(string $key): void
    {
        if (! isset($this->defined[$key])) {
            throw new CannotChangeAdmin(__('Only roles that came with the app can be reset.'));
        }

        CustomRole::query()->where('key', $key)->delete();
        $this->flush();
    }

    /** @return array<string, AdminRole> the roles from code that were removed, by key, as the app defines them */
    public function removed(): array
    {
        if (! $this->enabled() || ! Schema::hasColumn('foundation_admin_roles', 'removed')) {
            return [];
        }

        $keys = CustomRole::query()->where('removed', true)->pluck('key')->all();

        return array_intersect_key($this->defined, array_flip($keys));
    }

    /** The role as the app defined it, whatever has been changed since. */
    public function defaultFor(string $key): ?AdminRole
    {
        return $this->defined[$key] ?? null;
    }

    private function edited(CustomRole $row): AdminRole
    {
        $locked = $row->key === self::SYSTEM_ADMIN;

        return new AdminRole(
            $row->key,
            $row->label,
            $locked ? ['*'] : array_values((array) $row->abilities),
            $locked ? null : $row->reports_to,
            $row->description,
            overridden: true,
        );
    }

    /**
     * Everyone whose roles grant an ability: who is told when a ticket arrives, for one.
     *
     * @return \Illuminate\Support\Collection<int, Model>
     */
    public function usersWith(string $ability): \Illuminate\Support\Collection
    {
        $admins = app(Admins::class);
        $model = $admins->model();
        $found = collect();

        // System admins (the flag, or the app's own rule) can do everything.
        $found = $admins->hasResolver()
            ? $model::query()->get()->filter(fn ($user) => $admins->check($user))
            : $admins->query($model)->get();

        if ($this->enabled()) {
            $roles = array_keys(array_filter($this->all(), function (AdminRole $role) use ($ability) {
                foreach ($this->effectiveAbilities($role->key) as $pattern) {
                    if (self::matches($pattern, $ability)) {
                        return true;
                    }
                }

                return false;
            }));

            $ids = RoleAssignment::query()->whereIn('role', $roles)->pluck('user_id')->unique()->all();

            if ($ids !== []) {
                $found = $found->merge($model::query()->whereIn((new $model)->getKeyName(), $ids)->get());
            }
        }

        return $found->unique(fn ($user) => $user->getKey())->values();
    }

    /** How many people hold each role, for the Roles page. */
    public function holders(string $role): int
    {
        $count = $this->enabled() ? RoleAssignment::query()->where('role', $role)->count() : 0;

        if ($role === self::SYSTEM_ADMIN && ! app(Admins::class)->hasResolver()) {
            $count += app(Admins::class)->query(app(Admins::class)->model())->count();
        }

        return $count;
    }

    /** Forget what was worked out (after a change, and between tests). */
    public function flush(): void
    {
        $this->state()->all = null;
        $this->state()->held = [];
        $this->state()->enabled = null;
    }

    private function state(): AdminRoleState
    {
        return app(AdminRoleState::class);
    }

    /** @throws CannotChangeAdmin */
    private function guard(Model $user, string $role, ?object $actor): void
    {
        if (! $this->enabled()) {
            throw new CannotChangeAdmin(__('Admin levels are not turned on.'));
        }

        if ($role === self::SYSTEM_ADMIN) {
            throw new CannotChangeAdmin(__('System Admin is given and taken away on the People page by an existing system admin.'));
        }

        if ($this->get($role) === null) {
            throw new CannotChangeAdmin(__('That role does not exist.'));
        }

        if ($actor === null) {
            return;
        }

        if ($actor instanceof Model && $actor->is($user)) {
            throw new CannotChangeAdmin(__('You cannot change your own roles. Ask someone above you.'));
        }

        if (! isset($this->manageable($actor)[$role])) {
            throw new CannotChangeAdmin(__('You can only give or take away roles beneath your own.'));
        }
    }

    private function freshKey(string $label): string
    {
        $base = Str::slug($label, '_') ?: 'role';
        $key = $base;
        $n = 2;

        while ($this->get($key) !== null || CustomRole::query()->where('key', $key)->exists()) {
            $key = $base.'_'.$n++;
        }

        return $key;
    }

    private function registerDefaults(): void
    {
        // Spends money, so only System Admin ("*") holds it unless an app or a custom role grants it.
        if (config('foundation.ai.enabled')) {
            $this->ability('ai.manage', 'Set up AI providers and limits', 'AI access');
        }

        foreach ([
            ['panel', 'Open the Admin area', 'Admin area'],
            ['admin', 'Use the app\'s admin screens', 'Admin area'],
            ['system.view', 'See versions and health checks', 'Admin area'],
            ['setup.manage', 'Change keys and connections (Setup)', 'Admin area'],
            ['queue.manage', 'See, retry and delete failed jobs', 'Admin area'],
            ['texting.manage', 'Test texting', 'Admin area'],
            ['people.view', 'See everyone with an account', 'People'],
            ['people.manage', 'Approve accounts', 'People'],
            ['roles.assign', 'Give and take away roles beneath their own', 'People'],
            ['roles.manage', 'Create and change roles', 'People'],
            ['mcp.manage', 'Manage AI access (tokens and connected apps)', 'AI access'],
            ['mcp.use', 'Connect an AI agent to this app', 'AI access'],
            ['tickets.view', 'See every ticket and the queue', 'Feedback'],
            ['tickets.reply', 'Reply to tickets, add notes, change status, assign', 'Feedback'],
            ['tickets.manage', 'Set priority and tags, merge, delete and restore tickets, canned replies, export', 'Feedback'],
            ['accounts.view', 'See an account and its tickets', 'Feedback'],
            ['accounts.notes', 'Write private notes about an account', 'Feedback'],
        ] as [$key, $label, $group]) {
            $this->abilities[$key] = ['label' => $label, 'group' => $group];
        }

        // Plain English here; screens translate what they show with __().
        $this->defined[self::SYSTEM_ADMIN] = new AdminRole(self::SYSTEM_ADMIN, 'System Admin', ['*'], null, 'Everything, including roles and AI access.');
        $this->defined[self::ADMIN] = new AdminRole(self::ADMIN, 'Admin', [
            'admin', 'system.view', 'setup.manage', 'queue.manage', 'texting.manage', 'people.view', 'people.manage', 'roles.assign', 'tickets.manage',
        ], self::SYSTEM_ADMIN, 'Most things, except roles and AI access.');
        $this->defined[self::SUPPORT] = new AdminRole(self::SUPPORT, 'Support', ['tickets.view', 'tickets.reply', 'accounts.view', 'accounts.notes'], self::ADMIN, 'Reads and answers tickets, and keeps notes on accounts.');
    }
}
