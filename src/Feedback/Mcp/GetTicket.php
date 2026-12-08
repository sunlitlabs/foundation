<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunlit\Foundation\Feedback\Models\Message;

#[IsReadOnly]
class GetTicket extends FeedbackTool
{
    protected string $name = 'get_ticket';

    protected string $description = 'One ticket with its text, the whole conversation (replies, team notes and the timeline), attachments and the technical details the app captured.';

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->run($request, function () use ($request) {
            $ticket = $this->find($request);

            if ($ticket === null) {
                return $this->missing();
            }

            $ticket->load(['submitter', 'assignee', 'attachments', 'messages' => fn ($q) => $q->with('author')]);

            return Response::structured($this->ticketData($ticket) + [
                'body' => $ticket->body,
                'expected' => $ticket->expected,
                'page' => $ticket->page_url,
                'app_version' => $ticket->app_version,
                'technical_details' => $ticket->context,
                'rating' => $ticket->rating,
                'attachments' => $ticket->attachments->map(fn ($a) => ['name' => $a->name, 'kind' => $a->kind, 'size' => $a->size])->all(),
                'messages' => $ticket->messages->map(fn (Message $m) => $this->messageData($m))->all(),
            ]);
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return ['number' => $schema->integer()->description('The ticket number.')->required()];
    }
}
