<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Sunlit\Foundation\Feedback\Tickets;

class ReplyToTicket extends FeedbackTool
{
    protected string $name = 'reply_to_ticket';

    protected string $description = 'Send a reply the person will see (they are notified). Optionally set the status in the same step, for example waiting or resolved.';

    protected string $ability = 'tickets.reply';

    protected bool $writes = true;

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->run($request, function ($user) use ($request) {
            $ticket = $this->find($request);

            if ($ticket === null) {
                return $this->missing();
            }

            $message = app(Tickets::class)->reply($ticket, $user, (string) $request->get('body'), [], $request->get('status') ?: null, 'mcp');

            return Response::structured(['sent' => true, 'message_id' => $message->id, 'status' => $ticket->fresh()->status]);
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'number' => $schema->integer()->description('The ticket number.')->required(),
            'body' => $schema->string()->description('What to say to the person.')->required(),
            'status' => $schema->string()->description('Optional status to set after replying.'),
        ];
    }
}
