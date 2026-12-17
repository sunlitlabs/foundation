<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Sunlit\Foundation\Admin\AdminMenu;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Admin\CannotChangeAdmin;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Doctor\Result;
use Sunlit\Foundation\Mcp\McpOAuth;
use Sunlit\Foundation\Queue\FailedJobs;
use Sunlit\Foundation\Support\AppVersion;

/**
 * The Admin area (foundation.admin.routes): versions and health checks, links to the app's own
 * admin screens, people and what each may do. Each page needs the ability its route names, so a
 * role sees only its own part of it.
 */
class SystemAdminController extends Controller
{
    /**
     * The health checks, as JSON, fetched by the System page after it has loaded: some checks call
     * other services (Switchboard), and the page should not wait for them.
     */
    public function checks(Doctor $doctor): \Illuminate\Http\JsonResponse
    {
        // The discovery check calls this app over HTTP, which can deadlock a single-worker server.
        $results = $doctor->run(except: ['MCP OAuth discovery']);
        $rank = fn ($r) => match ($r->status) { Result::FAIL => 0, Result::WARN => 1, default => 2 };

        $list = collect($results)->map(fn ($r, $name) => ['name' => $name, 'status' => $r->status, 'message' => $r->message])->sortBy(fn ($r) => $rank((object) $r))->values();

        return response()->json(['checks' => $list, 'failing' => $list->where('status', Result::FAIL)->count(), 'warning' => $list->where('status', Result::WARN)->count()]);
    }

    public function index(Admins $admins, AdminRoles $roles): View
    {
        $model = $admins->model();
        $user = auth()->user();
        $can = fn (string $ability) => $roles->can($user, $ability);

        $showSystem = $can('system.view');

        // Error messages can quote data, so the list needs its own ability, not just system.view.
        $jobs = app(FailedJobs::class);
        $failedIds = $can('queue.manage') ? $jobs->ids() : null;
        // Nothing to say on a sync queue with nothing left over from before.
        if ($failedIds === [] && config('queue.default') === 'sync') {
            $failedIds = null;
        }

        return view('foundation::admin.system', [
            'showFailedJobs' => $failedIds !== null,
            'failedTotal' => count($failedIds ?? []),
            'failedJobs' => $jobs->describe(array_slice($failedIds ?? [], 0, 50)),
            'layout' => self::layout(),
            'showSystem' => $showSystem,
            'roleLine' => $roles->enabled() ? __('You are signed in as :roles.', ['roles' => collect($roles->rolesFor($user))->map(fn ($key) => __($roles->get($key)?->label ?? $key))->join(', ')]) : null,
            'app' => AppVersion::app(),
            'appLabel' => AppVersion::label(),
            'foundation' => AppVersion::foundation(),
            'facts' => ! $showSystem ? [] : [
                __('Environment') => app()->environment().(config('app.debug') ? ' ('.__('debug on').')' : ''),
                __('Address') => (string) config('app.url'),
                'PHP' => PHP_VERSION,
                'Laravel' => app()->version(),
                __('Database') => DB::connection()->getDriverName(),
                __('Cache / queue / sessions') => implode(' / ', [config('cache.default'), config('queue.default'), config('session.driver')]),
                __('Time zone') => (string) config('app.timezone'),
            ],
            'userCount' => $showSystem ? $model::query()->count() : 0,
            'adminCount' => $showSystem && ! $admins->hasResolver() ? $admins->query($model)->count() : null,
            'checksUrl' => route('foundation.admin.checks'),
            'sections' => collect(app(AdminMenu::class)->sections($user))->reject(fn ($section) => $section['key'] === AdminMenu::OVERVIEW)->values()->all(),
        ]);
    }

    public function users(Request $request, Admins $admins, AdminRoles $roles): View
    {
        $model = $admins->model();
        $search = trim((string) $request->query('q', ''));
        $table = (new $model)->getTable();
        $approval = Schema::hasColumn($table, 'approved_at');

        $users = $model::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%')))
            ->when(! $admins->hasResolver(), fn ($q) => $q->orderByDesc($admins->column()))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $actor = $request->user();
        $assigned = $roles->enabled()
            ? \Sunlit\Foundation\Admin\Models\RoleAssignment::query()->whereIn('user_id', $users->getCollection()->map(fn ($u) => (string) $u->getKey()))->get()->groupBy('user_id')->map(fn ($rows) => $rows->pluck('role')->all())->all()
            : [];

        return view('foundation::admin.users', [
            'layout' => self::layout(),
            'users' => $users,
            'search' => $search,
            'admins' => $admins,
            'roles' => $roles,
            'assigned' => $assigned,
            'manageable' => $roles->manageable($actor),
            'canToggle' => ! $admins->hasResolver() && $roles->isSystemAdmin($actor),
            'togglable' => ! $admins->hasResolver(),
            'canApprove' => $roles->can($actor, 'people.manage'),
            'approval' => $approval,
        ]);
    }

    public function toggleAdmin(Request $request, Admins $admins, AdminRoles $roles, string $user): RedirectResponse
    {
        abort_if($admins->hasResolver(), 404);
        // Only a System Admin makes or removes another one.
        abort_unless($roles->isSystemAdmin($request->user()), 404);

        $target = $this->find($admins, $user);
        $granting = ! $admins->check($target);

        try {
            $granting ? $admins->grant($target) : $admins->revoke($target, $request->user());
        } catch (CannotChangeAdmin $e) {
            return back()->withErrors(['users' => $e->getMessage()]);
        }

        return back()->with('status', $granting
            ? __(':name is now a system admin.', ['name' => $target->name])
            : __(':name is no longer a system admin.', ['name' => $target->name]));
    }

    /** Set the roles the signed-in admin may manage; every other role the person holds stays as it is. */
    public function syncRoles(Request $request, Admins $admins, AdminRoles $roles, string $user): RedirectResponse
    {
        $target = $this->find($admins, $user);
        $wanted = array_values(array_filter((array) $request->input('roles', []), 'is_string'));

        try {
            $changes = $roles->syncManageable($target, $wanted, $request->user());
        } catch (CannotChangeAdmin $e) {
            return back()->withErrors(['users' => $e->getMessage()]);
        }

        return back()->with('status', $changes['added'] === [] && $changes['removed'] === []
            ? __('Nothing changed for :name.', ['name' => $target->name])
            : __(':name\'s roles are saved.', ['name' => $target->name]));
    }

    /**
     * Add a person directly, whatever the registration mode (closed installs have no other way in).
     * They get an unusable password and a one-time link to choose their own, shown to the admin and
     * optionally emailed.
     */
    public function store(Request $request, Admins $admins): RedirectResponse
    {
        $model = $admins->model();
        $table = (new $model)->getTable();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', \Illuminate\Validation\Rule::unique($table, 'email')],
        ], [], ['email' => 'email address']);

        $person = new $model;
        $person->forceFill([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(40)),
        ]);
        if (Schema::hasColumn($table, 'approved_at')) {
            $person->forceFill(['approved_at' => now()]);
        }
        if (Schema::hasColumn($table, 'email_verified_at')) {
            $person->forceFill(['email_verified_at' => now()]);
        }
        $person->save();

        $message = __(':name was added.', ['name' => $person->name]);
        $link = null;
        $invitations = app(\Sunlit\Foundation\Invitations\Invitations::class);
        if ($invitations->enabled()) {
            // A link of their own to choose a password, good for days rather than an hour.
            $claim = $invitations->claimFor($person, $request->user());
            $link = $claim->url();
            if ($request->boolean('send') && $invitations->send($claim, email: true, text: false)['email'] === 'sent') {
                $message .= ' '.__('An email with the link to choose a password is on its way.');
            }
        } elseif (\Illuminate\Support\Facades\Route::has('password.reset')) {
            $token = \Illuminate\Support\Facades\Password::broker()->createToken($person);
            $link = route('password.reset', ['token' => $token, 'email' => $person->email]);
            if ($request->boolean('send')) {
                try {
                    \Illuminate\Support\Facades\Password::broker()->sendResetLink(['email' => $person->email]);
                    $message .= ' '.__('An email with the link to choose a password is on its way.');
                } catch (\Throwable $e) {
                    report($e);
                    $message .= ' '.__('The email could not be sent; share the link below instead.');
                }
            }
        }

        return back()->with('status', $message)->with('added_link', $link);
    }

    /** Delete an account. Never your own, and never a system admin (remove that first). */
    public function destroy(Request $request, Admins $admins, AdminRoles $roles, string $user): RedirectResponse
    {
        $target = $this->find($admins, $user);

        if ($target->is($request->user())) {
            return back()->withErrors(['users' => __('You cannot delete your own account here; use your profile page.')]);
        }
        if ($admins->check($target)) {
            return back()->withErrors(['users' => __('Remove their system admin rights before deleting the account.')]);
        }

        if ($roles->enabled()) {
            \Sunlit\Foundation\Admin\Models\RoleAssignment::query()->where('user_id', (string) $target->getKey())->delete();
        }
        $name = $target->name;
        $target->delete();

        return back()->with('status', __(':name was deleted.', ['name' => $name]));
    }

    public function approve(Admins $admins, string $user): RedirectResponse
    {
        $target = $this->find($admins, $user);
        abort_unless(Schema::hasColumn($target->getTable(), 'approved_at'), 404);

        $target->forceFill(['approved_at' => $target->approved_at ?? now()])->save();

        return back()->with('status', __(':name can now sign in.', ['name' => $target->name]));
    }

    /** Every Admin page is drawn in the package's own shell, so the area looks the same in every app. */
    public static function layout(): string
    {
        return 'foundation::admin.shell';
    }

    /** The app's own layout, for pages people reach outside the Admin area (their tickets, their invitations). */
    public static function appLayout(): string
    {
        return McpOAuth::resolveLayout((string) config('foundation.mcp.app_layout', 'app-layout'));
    }

    private function find(Admins $admins, string $id): Model
    {
        $model = $admins->model();

        return $model::query()->findOrFail($id);
    }
}
