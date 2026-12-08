<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\Models\AccountNote;
use Sunlit\Foundation\Feedback\Models\Ticket;

/**
 * An account on one page for the team: who it is, every ticket it opened (open and closed), and the
 * private notes staff keep about it. An account is a person, or (when the app names them) a household,
 * a campaign group or a workspace. Notes are never shown to the account.
 */
class AdminAccountsController extends Controller
{
    public function __construct(private Feedback $feedback) {}

    public function person(Request $request, Admins $admins, string $user): View
    {
        $model = $admins->model();
        $person = $model::query()->findOrFail($user);

        return $this->page($request, $person, (string) ($person->name ?? __('Someone')), (string) ($person->email ?? ''),
            fn ($q) => $q->where('user_id', (string) $person->getKey()),
            route('foundation.admin.feedback.people.notes', $person->getKey()),
        );
    }

    public function account(Request $request, string $key, string $id): View
    {
        $info = $this->feedback->accountModels()[$key] ?? abort(404);
        $account = $info['class']::query()->findOrFail($id);

        return $this->page($request, $account, (string) ($account->{$info['name']} ?? $info['label']), __($info['label']),
            fn ($q) => $q->where('account_type', $account->getMorphClass())->where('account_id', (string) $account->getKey()),
            route('foundation.admin.feedback.accounts.notes', [$key, $account->getKey()]),
        );
    }

    public function storePersonNote(Request $request, Admins $admins, string $user): RedirectResponse
    {
        $model = $admins->model();

        return $this->saveNote($request, $model::query()->findOrFail($user));
    }

    public function storeAccountNote(Request $request, string $key, string $id): RedirectResponse
    {
        $info = $this->feedback->accountModels()[$key] ?? abort(404);

        return $this->saveNote($request, $info['class']::query()->findOrFail($id));
    }

    public function updateNote(Request $request, AccountNote $note): RedirectResponse
    {
        $data = $request->validate(['body' => ['sometimes', 'required', 'string', 'max:5000'], 'pinned' => ['sometimes', 'boolean']]);

        $note->fill(array_filter([
            'body' => isset($data['body']) ? trim($data['body']) : null,
            'pinned' => $request->has('pinned') ? $request->boolean('pinned') : null,
        ], fn ($value) => $value !== null))->save();

        return back()->with('status', __('Note saved.'));
    }

    public function destroyNote(AccountNote $note): RedirectResponse
    {
        $note->delete();

        return back()->with('status', __('Note deleted.'));
    }

    // -----------------------------------------------------------------------------------------

    /** @param \Closure(\Illuminate\Database\Eloquent\Builder): mixed $scope */
    private function page(Request $request, Model $subject, string $name, string $detail, \Closure $scope, string $noteAction): View
    {
        $tickets = Ticket::withTrashed()->tap($scope);
        $open = (clone $tickets)->whereNull('deleted_at')->inStates([Feedback::OPEN, Feedback::PENDING, Feedback::TRACKED])->orderByDesc('last_activity_at')->get();
        $done = (clone $tickets)->whereNull('deleted_at')->inStates([Feedback::RESOLVED, Feedback::CLOSED])->orderByDesc('last_activity_at')->limit(50)->get();
        $roles = app(AdminRoles::class);

        return view('foundation::admin.feedback.account', [
            'layout' => SystemAdminController::layout(),
            'feedback' => $this->feedback,
            'subject' => $subject,
            'name' => $name,
            'detail' => $detail,
            'open' => $open,
            'done' => $done,
            'deleted' => (clone $tickets)->onlyTrashed()->count(),
            'rating' => round((float) (clone $tickets)->whereNotNull('rating')->avg('rating'), 1),
            'roleLabels' => $subject instanceof Model && $roles->enabled() ? collect($roles->rolesFor($subject))->map(fn ($key) => __($roles->get($key)?->label ?? $key))->all() : [],
            'notes' => AccountNote::query()
                ->where('noteable_type', $subject->getMorphClass())->where('noteable_id', (string) $subject->getKey())
                ->orderByDesc('pinned')->orderByDesc('id')->with('author')->get(),
            'noteAction' => $noteAction,
            'canNotes' => $this->feedback->isStaff($request->user(), 'accounts.notes'),
        ]);
    }

    private function saveNote(Request $request, Model $subject): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'pinned' => ['nullable', 'boolean']]);

        AccountNote::query()->create([
            'noteable_type' => $subject->getMorphClass(),
            'noteable_id' => (string) $subject->getKey(),
            'author_id' => (string) $request->user()->getKey(),
            'body' => trim($data['body']),
            'pinned' => $request->boolean('pinned'),
        ]);

        return back()->with('status', __('Note added. Only the team can see it.'));
    }
}
