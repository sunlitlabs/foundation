<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\Models\Ticket;
use Sunlit\Foundation\Feedback\Models\Vote;

/**
 * The ideas board: every public idea, to read, search, vote on and comment on. Signed-in people only.
 */
class IdeasController extends Controller
{
    public function __construct(private Feedback $feedback) {}

    public function index(Request $request): View
    {
        abort_unless(config('foundation.feedback.ideas.enabled', true), 404);

        $show = in_array($request->query('show'), ['planned', 'shipped', 'all'], true) ? $request->query('show') : 'open';
        $sort = $request->query('sort') === 'new' ? 'new' : 'top';
        $search = trim((string) $request->query('q', ''));

        $query = Ticket::query()->onBoard()->search($search);

        // "Open" is what people can still vote on; planned and shipped are the roadmap.
        $statuses = [
            'open' => $this->feedback->statusKeysIn(Feedback::OPEN, Feedback::PENDING),
            'planned' => $this->feedback->statusKeysIn(Feedback::TRACKED),
            'shipped' => $this->feedback->statusKeysIn(Feedback::RESOLVED),
        ];

        if ($show !== 'all') {
            $query->whereIn('status', $statuses[$show]);
        } else {
            $query->whereNotIn('status', $this->feedback->statusKeysIn(Feedback::CLOSED));
        }

        $ideas = $query
            ->withCount(['messages as replies_count' => fn ($q) => $q->where('kind', 'reply')])
            ->when($sort === 'top', fn ($q) => $q->orderByDesc('votes_count')->orderByDesc('id'), fn ($q) => $q->orderByDesc('id'))
            ->paginate(20)
            ->withQueryString();

        $counts = [];
        foreach ($statuses as $key => $keys) {
            $counts[$key] = Ticket::query()->onBoard()->search($search)->whereIn('status', $keys)->count();
        }

        return view('foundation::feedback.ideas', [
            'layout' => SystemAdminController::appLayout(),
            'feedback' => $this->feedback,
            'ideas' => $ideas,
            'show' => $show,
            'sort' => $sort,
            'search' => $search,
            'counts' => $counts,
            'voted' => Vote::query()->where('user_id', (string) $request->user()->getKey())->whereIn('ticket_id', $ideas->pluck('id'))->pluck('ticket_id')->all(),
        ]);
    }
}
