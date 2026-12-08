<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Feedback\Models\AccountNote;

class AddPersonNote extends FeedbackTool
{
    protected string $name = 'add_person_note';

    protected string $description = 'Keep a private note about a person, for the team. It is never shown to them.';

    protected string $ability = 'accounts.notes';

    protected bool $writes = true;

    public function handle(Request $request): Response|\Laravel\Mcp\ResponseFactory
    {
        return $this->run($request, function ($user) use ($request) {
            $model = app(Admins::class)->model();
            $person = $model::query()->find($request->get('user_id'));
            $body = trim((string) $request->get('body'));

            if ($person === null || $body === '') {
                return Response::error('Give an existing person and a note.');
            }

            $note = AccountNote::query()->create([
                'noteable_type' => $person->getMorphClass(),
                'noteable_id' => (string) $person->getKey(),
                'author_id' => (string) $user->getKey(),
                'body' => mb_substr($body, 0, 5000),
                'pinned' => (bool) $request->get('pinned'),
            ]);

            return Response::structured(['added' => true, 'note_id' => $note->id]);
        });
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'user_id' => $schema->string()->description('The person\'s user id.')->required(),
            'body' => $schema->string()->description('The note.')->required(),
            'pinned' => $schema->boolean()->description('Pin it to the top.'),
        ];
    }
}
