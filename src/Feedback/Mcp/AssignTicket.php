<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\Tickets;

class AssignTicket extends FeedbackTool
{
    protected string $name = 'assign_ticket';

    protected string $description = 'Give a ticket to a teammate by their user id, to yourself with assignee "me", or to nobody by leaving assignee empty.';

    protected string $ability = 'tickets.reply';

    protected bool $writes = true;

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->run($request, function ($user) use ($request) {
            $ticket = $this->find($request);

            if ($ticket === null) {
                return $this->missing();
            }

            $who = (string) $request->get('assignee', '');
            $assignee = $who === '' ? null : ($who === 'me' ? $user : app(Feedback::class)->staff('tickets.reply')->first(fn ($u) => (string) $u->getKey() === $who));

            if ($who !== '' && $assignee === null) {
                return Response::error('That person is not on the team.');
            }

            return Response::structured($this->ticketData(app(Tickets::class)->assign($ticket, $assignee, $user)));
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'number' => $schema->integer()->description('The ticket number.')->required(),
            'assignee' => $schema->string()->description('A teammate\'s user id, "me", or empty for nobody.'),
        ];
    }
}
