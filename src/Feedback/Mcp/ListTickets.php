<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\Models\Ticket;

#[IsReadOnly]
class ListTickets extends FeedbackTool
{
    protected string $name = 'list_tickets';

    protected string $description = 'Feedback tickets (problems, ideas, questions), oldest-waiting first. view: needs (default, waiting for the team), mine, unassigned, waiting (on the person), tracked, done, all.';

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->run($request, function ($user) use ($request) {
            $me = (string) $user->getKey();
            $live = [Feedback::OPEN, Feedback::PENDING, Feedback::TRACKED];

            $query = Ticket::query()->with(['submitter', 'assignee'])
                ->when($request->get('type'), fn ($q, $type) => $q->where('type', $type))
                ->when($request->get('status'), fn ($q, $status) => $q->where('status', $status))
                ->when($request->get('q'), fn ($q, $term) => $q->search((string) $term));

            match ((string) ($request->get('view') ?: 'needs')) {
                'mine' => $query->where('assigned_to', $me)->inStates($live),
                'unassigned' => $query->whereNull('assigned_to')->inStates($live),
                'waiting' => $query->inStates([Feedback::PENDING]),
                'tracked' => $query->inStates([Feedback::TRACKED]),
                'done' => $query->inStates([Feedback::RESOLVED, Feedback::CLOSED]),
                'all' => $query,
                default => $query->needsAnswer(),
            };

            $tickets = $query->orderBy('last_user_activity_at')->limit(min((int) ($request->get('limit') ?: 25), 100))->get();

            return Response::structured(['tickets' => $tickets->map(fn (Ticket $t) => $this->ticketData($t))->all()]);
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'view' => $schema->string()->description('needs, mine, unassigned, waiting, tracked, done or all. Default needs.'),
            'type' => $schema->string()->description('bug, feature or support.'),
            'status' => $schema->string()->description('An exact status key, such as in_progress.'),
            'q' => $schema->string()->description('Words in the subject or text, or a #number.'),
            'limit' => $schema->integer()->description('Default 25, at most 100.'),
        ];
    }
}
