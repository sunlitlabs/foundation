<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Mcp\McpOAuth;
use Sunlit\Foundation\Support\AppVersion;

/**
 * The system admin area (foundation.admin.routes): versions and health checks, links to the
 * app's own admin screens, and who is a system admin. Behind the "admin" middleware.
 */
class SystemAdminController extends Controller
{
    public function index(Admins $admins, Doctor $doctor): View
    {
        $model = $admins->model();
        $links = $admins->links();

        if (McpOAuth::enabled()) {
            array_unshift($links, ['label' => __('Connected apps'), 'url' => route('foundation.connected-apps.admin'), 'description' => __('AI apps people connected over OAuth, and blocking them.')]);
        }

        if (config('foundation.admin.users_link', true)) {
            array_unshift($links, ['label' => __('Users and system admins'), 'url' => route('foundation.admin.users'), 'description' => __('Everyone with an account, and who can manage the whole system.')]);
        }

        return view('foundation::admin.system', [
            'layout' => self::layout(),
            'app' => AppVersion::app(),
            'appLabel' => AppVersion::label(),
            'foundation' => AppVersion::foundation(),
            'facts' => [
                __('Environment') => app()->environment().(config('app.debug') ? ' ('.__('debug on').')' : ''),
                __('Address') => (string) config('app.url'),
                'PHP' => PHP_VERSION,
                'Laravel' => app()->version(),
                __('Database') => DB::connection()->getDriverName(),
                __('Cache / queue / sessions') => implode(' / ', [config('cache.default'), config('queue.default'), config('session.driver')]),
                __('Time zone') => (string) config('app.timezone'),
            ],
            'userCount' => $model::query()->count(),
            'adminCount' => $admins->hasResolver() ? null : $admins->query($model)->count(),
            // The discovery check calls this app over HTTP, which can deadlock a single-worker server.
            'checks' => $doctor->run(except: ['MCP OAuth discovery']),
            'links' => $links,
        ]);
    }

    public function users(Request $request, Admins $admins): View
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

        return view('foundation::admin.users', [
            'layout' => self::layout(),
            'users' => $users,
            'search' => $search,
            'admins' => $admins,
            'canToggle' => ! $admins->hasResolver(),
            'approval' => $approval,
        ]);
    }

    public function toggleAdmin(Request $request, Admins $admins, string $user): RedirectResponse
    {
        abort_if($admins->hasResolver(), 404);

        $target = $this->find($admins, $user);
        $column = $admins->column();

        if ($admins->check($target)) {
            if ($target->is($request->user())) {
                return back()->withErrors(['users' => __('You cannot remove your own system admin rights. Ask another admin, or use php artisan foundation:admin.')]);
            }

            if ($admins->isLast($target, $admins->model())) {
                return back()->withErrors(['users' => __('There must always be at least one system admin.')]);
            }
        }

        $target->forceFill([$column => ! $admins->check($target)]);

        // A new admin can always sign in, in apps that approve accounts.
        if ($target->{$column} && Schema::hasColumn($target->getTable(), 'approved_at')) {
            $target->approved_at ??= now();
        }

        $target->save();

        return back()->with('status', $target->{$column}
            ? __(':name is now a system admin.', ['name' => $target->name])
            : __(':name is no longer a system admin.', ['name' => $target->name]));
    }

    public function approve(Admins $admins, string $user): RedirectResponse
    {
        $target = $this->find($admins, $user);
        abort_unless(Schema::hasColumn($target->getTable(), 'approved_at'), 404);

        $target->forceFill(['approved_at' => $target->approved_at ?? now()])->save();

        return back()->with('status', __(':name can now sign in.', ['name' => $target->name]));
    }

    public static function layout(): string
    {
        return McpOAuth::resolveLayout((string) (config('foundation.admin.layout') ?? config('foundation.mcp.app_layout', 'app-layout')));
    }

    private function find(Admins $admins, string $id): Model
    {
        $model = $admins->model();

        return $model::query()->findOrFail($id);
    }
}
