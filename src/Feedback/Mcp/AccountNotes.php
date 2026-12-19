<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Feedback\Models\AccountNote;
use Sunlit\Foundation\Feedback\Models\Ticket;

#[IsReadOnly]
class AccountNotes extends FeedbackTool
{
    protected string $name = 'get_person_notes';

    protected string $description = 'What the team knows about a person: their private notes and every ticket they opened. Notes are never shown to the person.';

    protected string $ability = 'accounts.view';

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->run($request, function () use ($request) {
            $model = app(Admins::class)->model();
            $person = $model::query()->find($request->get('user_id'));

            if ($person === null) {
                return Response::error('There is no such person.');
            }

            return Response::structured([
                'person' => $person->name,
                'notes' => AccountNote::query()->where('noteable_type', $person->getMorphClass())->where('noteable_id', (string) $person->getKey())
                    ->orderByDesc('pinned')->orderByDesc('id')->with('author')->get()
                    ->map(fn (AccountNote $n) => ['id' => $n->id, 'body' => $n->body, 'pinned' => $n->pinned, 'by' => $n->author?->name, 'at' => \Sunlit\Foundation\Support\Utc::iso($n->created_at)])->all(),
                'tickets' => Ticket::query()->where('user_id', (string) $person->getKey())->orderByDesc('id')->limit(50)->get()
                    ->map(fn (Ticket $t) => $this->ticketData($t))->all(),
            ]);
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return ['user_id' => $schema->string()->description('The person\'s user id (person_id on a ticket).')->required()];
    }
}
