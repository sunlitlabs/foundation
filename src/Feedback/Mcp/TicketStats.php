<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\Models\Ticket;

#[IsReadOnly]
class TicketStats extends FeedbackTool
{
    protected string $name = 'ticket_stats';

    protected string $description = 'How the queue is doing: tickets waiting for the team, by kind and state, the longest wait, the average time to a first answer and the average rating.';

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->run($request, function () {
            $feedback = app(Feedback::class);
            $byState = [];

            foreach ([Feedback::OPEN, Feedback::PENDING, Feedback::TRACKED, Feedback::RESOLVED, Feedback::CLOSED] as $state) {
                $byState[$state] = Ticket::query()->inStates([$state])->count();
            }

            $answered = Ticket::query()->whereNotNull('first_response_at')->get(['created_at', 'first_response_at']);

            return Response::structured([
                'waiting_for_the_team' => Ticket::query()->needsAnswer()->count(),
                'by_state' => $byState,
                'by_type' => Ticket::query()->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type')->all(),
                'longest_wait' => Ticket::query()->needsAnswer()->min('last_user_activity_at'),
                'average_hours_to_first_answer' => $answered->isEmpty() ? null : round($answered->avg(fn ($t) => $t->created_at->diffInMinutes($t->first_response_at)) / 60, 1),
                'average_rating' => ($rating = Ticket::query()->whereNotNull('rating')->avg('rating')) !== null ? round((float) $rating, 2) : null,
                'unassigned_and_open' => Ticket::query()->needsAnswer()->whereNull('assigned_to')->count(),
                'types' => $feedback->typeKeys(),
            ]);
        });
    }
}
