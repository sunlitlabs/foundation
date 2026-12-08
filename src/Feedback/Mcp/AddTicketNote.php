<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Sunlit\Foundation\Feedback\Tickets;

class AddTicketNote extends FeedbackTool
{
    protected string $name = 'add_ticket_note';

    protected string $description = 'Add a note only the team can see. @Name mentions a teammate.';

    protected string $ability = 'tickets.reply';

    protected bool $writes = true;

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->run($request, function ($user) use ($request) {
            $ticket = $this->find($request);

            if ($ticket === null) {
                return $this->missing();
            }

            $note = app(Tickets::class)->note($ticket, $user, (string) $request->get('body'));

            return Response::structured(['added' => true, 'message_id' => $note->id]);
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'number' => $schema->integer()->description('The ticket number.')->required(),
            'body' => $schema->string()->description('The note.')->required(),
        ];
    }
}
