<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Sunlit\Foundation\Feedback\Tickets;

class SetTicketStatus extends FeedbackTool
{
    protected string $name = 'set_ticket_status';

    protected string $description = 'Change a ticket\'s status (one its kind has, such as in_progress, waiting, resolved, fixed, shipped, closed). The people who follow it are told.';

    protected string $ability = 'tickets.reply';

    protected bool $writes = true;

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->run($request, function ($user) use ($request) {
            $ticket = $this->find($request);

            if ($ticket === null) {
                return $this->missing();
            }

            $updated = app(Tickets::class)->setStatus($ticket, (string) $request->get('status'), $user);

            return Response::structured($this->ticketData($updated));
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'number' => $schema->integer()->description('The ticket number.')->required(),
            'status' => $schema->string()->description('The new status key.')->required(),
        ];
    }
}
