<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\Models\AccountNote;
use Sunlit\Foundation\Feedback\Models\CannedReply;
use Sunlit\Foundation\Feedback\Models\Ticket;
use Sunlit\Foundation\Feedback\TicketException;
use Sunlit\Foundation\Feedback\Tickets;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The team's side of feedback: the queue, a ticket with everything about it, and the actions on it.
 * Each route carries the ability it needs (tickets.view, tickets.reply, tickets.manage), so Support can
 * read and answer while only managers merge, delete and change priorities.
 */
class AdminFeedbackController extends Controller
{
    public function __construct(private Feedback $feedback, private Tickets $tickets) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $view = (string) $request->query('view', 'needs');
        $sort = (string) $request->query('sort', '');
        $views = $this->views($user);
        $view = isset($views[$view]) ? $view : 'needs';

        $query = $this->base($request);
        $views[$view]['scope']($query);

        $tickets = $query
            ->with(['submitter', 'assignee'])
            ->when($sort === 'priority', fn ($q) => $q->orderByRaw("case priority when 'urgent' then 3 when 'high' then 2 when 'normal' then 1 else 0 end desc")->orderBy('last_user_activity_at'))
            ->when($sort === 'new', fn ($q) => $q->orderByDesc('id'))
            ->when($sort === 'votes', fn ($q) => $q->orderByDesc('votes_count'))
            // Waiting longest first is what the queue is for; other views show the latest activity first.
            ->when($sort === '' || ! in_array($sort, ['priority', 'new', 'votes'], true), fn ($q) => $view === 'needs' ? $q->orderBy('last_user_activity_at') : $q->orderByDesc('last_activity_at'))
            ->paginate(25)
            ->withQueryString();

        $counts = [];
        foreach ($views as $key => $definition) {
            $counts[$key] = $this->count($definition['scope'], $request);
        }

        return view('foundation::admin.feedback.index', [
            'layout' => SystemAdminController::layout(),
            'feedback' => $this->feedback,
            'views' => $views,
            'view' => $view,
            'counts' => $counts,
            'tickets' => $tickets,
            'filters' => $request->only(['type', 'priority', 'q', 'sort']),
            'canManage' => $this->feedback->isStaff($user, 'tickets.manage'),
            'canReply' => $this->feedback->isStaff($user, 'tickets.reply'),
            'staff' => $this->feedback->staff('tickets.reply'),
            'oldest' => Ticket::query()->needsAnswer()->min('last_user_activity_at'),
        ]);
    }

    public function show(Request $request, int $number): View
    {
        $ticket = Ticket::withTrashed()->where('number', $number)->firstOrFail();
        $user = $request->user();

        $ticket->load([
            'submitter', 'assignee', 'mergedInto', 'revisions.editor',
            'attachments' => fn ($q) => $q->whereNull('message_id'),
            'messages' => fn ($q) => $q->withTrashed()->with(['author', 'attachments', 'revisions.editor']),
        ]);

        $submitter = $ticket->submitter;
        $account = $ticket->account();

        return view('foundation::admin.feedback.show', [
            'layout' => SystemAdminController::layout(),
            'feedback' => $this->feedback,
            'ticket' => $ticket,
            'viewer' => $user,
            'canReply' => $this->feedback->isStaff($user, 'tickets.reply'),
            'canManage' => $this->feedback->isStaff($user, 'tickets.manage'),
            'canNotes' => $this->feedback->isStaff($user, 'accounts.notes'),
            'canAccounts' => $this->feedback->isStaff($user, 'accounts.view'),
            'staff' => $this->feedback->staff('tickets.reply'),
            'canned' => CannedReply::query()->where(fn ($q) => $q->whereNull('type')->orWhere('type', $ticket->type))->orderBy('title')->get(['id', 'title', 'body']),
            'submitterNotes' => $submitter !== null ? $this->notesFor($submitter)->limit(5)->get() : collect(),
            'account' => $account,
            'accountKey' => $account !== null ? $this->feedback->accountKeyFor($account) : null,
            'others' => $submitter !== null
                ? Ticket::withTrashed()->where('user_id', (string) $submitter->getKey())->whereKeyNot($ticket->id)->orderByDesc('id')->limit(6)->get()
                : collect(),
            'voted' => $this->tickets->hasVoted($ticket, $user),
        ]);
    }

    public function reply(Request $request, int $number): RedirectResponse
    {
        $ticket = $this->find($number);
        $data = $request->validate([
            'kind' => ['required', 'in:reply,note'],
            'body' => ['nullable', 'string', 'max:10000'],
            'status' => ['nullable', 'string', 'max:32'],
            'files' => ['nullable', 'array', 'max:'.(int) config('foundation.feedback.attachments.max_files', 5)],
            'files.*' => ['file'],
        ]);

        try {
            if ($data['kind'] === 'note') {
                $this->tickets->note($ticket, $request->user(), (string) ($data['body'] ?? ''));
                $status = __('Note added. Only the team can see it.');
            } else {
                $this->tickets->reply($ticket, $request->user(), (string) ($data['body'] ?? ''), $request->file('files', []), $data['status'] ?? null);
                $status = __('Reply sent.');
            }
        } catch (TicketException $e) {
            return back()->withInput()->withErrors(['feedback' => $e->getMessage()]);
        }

        return back()->with('status', $status);
    }

    public function status(Request $request, int $number): RedirectResponse
    {
        $ticket = $this->find($number);
        $data = $request->validate(['status' => ['required', 'string', 'max:32']]);

        return $this->attempt(fn () => $this->tickets->setStatus($ticket, $data['status'], $request->user()), __('Status changed.'));
    }

    public function assign(Request $request, int $number): RedirectResponse
    {
        $ticket = $this->find($number);
        $data = $request->validate(['assignee' => ['nullable', 'string', 'max:64']]);
        $assignee = filled($data['assignee'] ?? null) ? $this->feedback->staff('tickets.reply')->first(fn ($u) => (string) $u->getKey() === $data['assignee']) : null;

        if (filled($data['assignee'] ?? null) && $assignee === null) {
            return back()->withErrors(['feedback' => __('Only someone on the team can have a ticket.')]);
        }

        return $this->attempt(fn () => $this->tickets->assign($ticket, $assignee, $request->user()), $assignee ? __('Assigned.') : __('Unassigned.'));
    }

    public function update(Request $request, int $number): RedirectResponse
    {
        $ticket = $this->find($number);
        $data = $request->validate([
            'priority' => ['nullable', 'string', 'max:16'],
            'category' => ['nullable', 'string', 'max:64'],
            'tags' => ['nullable', 'string', 'max:300'],
            'type' => ['nullable', 'string', 'max:24'],
            'is_public' => ['nullable', 'boolean'],
        ]);

        $attributes = array_filter([
            'priority' => $data['priority'] ?? null,
            'type' => $data['type'] ?? null,
        ]);

        if ($request->has('category')) {
            $attributes['category'] = $data['category'] ?? null;
        }

        if ($request->has('tags')) {
            $attributes['tags'] = array_filter(array_map('trim', explode(',', (string) ($data['tags'] ?? ''))));
        }

        if ($request->has('is_public')) {
            $attributes['is_public'] = $request->boolean('is_public');
        }

        return $this->attempt(fn () => $this->tickets->update($ticket, $attributes, $request->user()), __('Saved.'));
    }

    public function merge(Request $request, int $number): RedirectResponse
    {
        $ticket = $this->find($number);
        $data = $request->validate(['into' => ['required', 'integer', 'min:1']]);
        $into = Ticket::query()->where('number', $data['into'])->first();

        if ($into === null) {
            return back()->withErrors(['feedback' => __('There is no ticket #:number.', ['number' => $data['into']])]);
        }

        return $this->attempt(fn () => $this->tickets->merge($ticket, $into, $request->user()), __('Folded into #:number.', ['number' => $into->number]));
    }

    public function destroy(Request $request, int $number): RedirectResponse
    {
        $ticket = $this->find($number);

        try {
            $this->tickets->delete($ticket, $request->user());
        } catch (TicketException $e) {
            return back()->withErrors(['feedback' => $e->getMessage()]);
        }

        return redirect()->route('foundation.admin.feedback', ['view' => 'trash'])->with('status', __('Deleted. It is in the bin for now.'));
    }

    public function restore(Request $request, int $number): RedirectResponse
    {
        $ticket = $this->find($number);

        return $this->attempt(fn () => $this->tickets->restore($ticket, $request->user()), __('Restored.'));
    }

    /** Do one thing to several tickets from the queue. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
            'action' => ['required', 'string', 'max:60'],
        ]);

        [$action, $argument] = array_pad(explode(':', $data['action'], 2), 2, null);
        $actor = $request->user();
        $done = 0;
        $failed = 0;

        Ticket::withTrashed()->whereIn('number', $data['ids'])->each(function (Ticket $ticket) use ($action, $argument, $actor, &$done, &$failed) {
            try {
                match ($action) {
                    'assign_me' => $this->tickets->assign($ticket, $actor, $actor),
                    'unassign' => $this->tickets->assign($ticket, null, $actor),
                    'status' => $this->tickets->setStatus($ticket, (string) $argument, $actor),
                    'priority' => $this->tickets->update($ticket, ['priority' => (string) $argument], $actor),
                    'delete' => $this->tickets->delete($ticket, $actor),
                    'restore' => $this->tickets->restore($ticket, $actor),
                    default => throw new TicketException(__('Unknown action.')),
                };
                $done++;
            } catch (TicketException) {
                $failed++;
            }
        });

        return back()->with('status', trans_choice(':count ticket updated.|:count tickets updated.', $done).($failed ? ' '.trans_choice(':count could not be changed.|:count could not be changed.', $failed) : ''));
    }

    /** The current list as a spreadsheet. */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->base($request);
        $views = $this->views($request->user());
        $views[isset($views[$request->query('view')]) ? $request->query('view') : 'all']['scope']($query);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Number', 'Type', 'Status', 'Priority', 'Subject', 'Person', 'Assigned to', 'Opened', 'First answer', 'Closed', 'Votes', 'Rating']);

            $query->with(['submitter', 'assignee'])->orderBy('number')->chunk(200, function ($tickets) use ($out) {
                foreach ($tickets as $ticket) {
                    fputcsv($out, array_map(fn ($cell) => $this->safeCell($cell), [
                        $ticket->number, $ticket->type, $ticket->status, $ticket->priority, $ticket->subject,
                        $ticket->submitter?->name, $ticket->assignee?->name,
                        \Sunlit\Foundation\Support\Utc::iso($ticket->created_at), \Sunlit\Foundation\Support\Utc::iso($ticket->first_response_at), \Sunlit\Foundation\Support\Utc::iso($ticket->closed_at),
                        $ticket->votes_count, $ticket->rating,
                    ]));
                }
            });

            fclose($out);
        }, 'feedback-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    // -----------------------------------------------------------------------------------------

    /**
     * The tabs of the queue. "needs" is what the badge counts.
     *
     * @return array<string, array{label: string, scope: \Closure}>
     */
    private function views(?object $user): array
    {
        $me = $user !== null && method_exists($user, 'getKey') ? (string) $user->getKey() : '';
        $live = [Feedback::OPEN, Feedback::PENDING, Feedback::TRACKED];

        return [
            'needs' => ['label' => __('Needs an answer'), 'scope' => fn (Builder $q) => $q->needsAnswer()],
            'mine' => ['label' => __('Mine'), 'scope' => fn (Builder $q) => $q->where('assigned_to', $me)->inStates($live)],
            'unassigned' => ['label' => __('Unassigned'), 'scope' => fn (Builder $q) => $q->whereNull('assigned_to')->inStates($live)],
            'waiting' => ['label' => __('Waiting on them'), 'scope' => fn (Builder $q) => $q->inStates([Feedback::PENDING])],
            'tracked' => ['label' => __('Planned and in progress'), 'scope' => fn (Builder $q) => $q->inStates([Feedback::TRACKED])],
            'done' => ['label' => __('Done'), 'scope' => fn (Builder $q) => $q->inStates([Feedback::RESOLVED, Feedback::CLOSED])],
            'all' => ['label' => __('Everything'), 'scope' => fn (Builder $q) => $q],
            'trash' => ['label' => __('Deleted'), 'scope' => fn (Builder $q) => $q->onlyTrashed()],
        ];
    }

    /** The query before the tab narrows it: the filters above the list. */
    private function base(Request $request): Builder
    {
        return Ticket::query()
            ->when($request->filled('type'), fn ($q) => $q->where('type', (string) $request->query('type')))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', (string) $request->query('priority')))
            ->when($request->filled('q'), fn ($q) => $q->search((string) $request->query('q')));
    }

    private function count(\Closure $scope, Request $request): int
    {
        $query = $this->base($request);
        $scope($query);

        return $query->count();
    }

    private function find(int $number): Ticket
    {
        return Ticket::withTrashed()->where('number', $number)->firstOrFail();
    }

    private function attempt(\Closure $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (TicketException $e) {
            return back()->withErrors(['feedback' => $e->getMessage()]);
        }

        return back()->with('status', $done);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<AccountNote> */
    private function notesFor(object $model): \Illuminate\Database\Eloquent\Builder
    {
        return AccountNote::query()
            ->where('noteable_type', $model->getMorphClass())
            ->where('noteable_id', (string) $model->getKey())
            ->orderByDesc('pinned')->orderByDesc('id')->with('author');
    }

    /** A spreadsheet reads a leading = + - @ as a formula: defuse what people typed. */
    private function safeCell(mixed $cell): mixed
    {
        return is_string($cell) && $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }
}
