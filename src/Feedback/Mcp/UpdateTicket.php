<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Sunlit\Foundation\Feedback\Tickets;

class UpdateTicket extends FeedbackTool
{
    protected string $name = 'update_ticket';

    protected string $description = 'Change a ticket\'s priority, tags, topic, kind, or whether an idea is shown on the ideas board. Only what you pass is changed.';

    protected string $ability = 'tickets.manage';

    protected bool $writes = true;

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->run($request, function ($user) use ($request) {
            $ticket = $this->find($request);

            if ($ticket === null) {
                return $this->missing();
            }

            $attributes = [];
            foreach (['priority', 'category', 'type'] as $field) {
                if ($request->has($field)) {
                    $attributes[$field] = $request->get($field);
                }
            }

            if ($request->has('tags')) {
                $attributes['tags'] = (array) $request->get('tags');
            }

            if ($request->has('is_public')) {
                $attributes['is_public'] = (bool) $request->get('is_public');
            }

            return Response::structured($this->ticketData(app(Tickets::class)->update($ticket, $attributes, $user)));
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'number' => $schema->integer()->description('The ticket number.')->required(),
            'priority' => $schema->string()->description('low, normal, high or urgent.'),
            'tags' => $schema->array()->items($schema->string())->description('Replaces the tags.'),
            'category' => $schema->string()->description('A topic the app offers, or empty for none.'),
            'type' => $schema->string()->description('bug, feature or support.'),
            'is_public' => $schema->boolean()->description('Show an idea on the ideas board.'),
        ];
    }
}
