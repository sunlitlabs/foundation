<?php

namespace Sunlit\Foundation\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunlit\Foundation\Admin\Admins;

#[IsReadOnly]
class ListPeople extends SystemTool
{
    protected string $name = 'list_people';

    protected string $description = 'Accounts on this site, newest first, with whether each is approved and a system admin.';

    protected string $ability = 'people.view';

    public function handle(Request $request): Response|ResponseFactory
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $admins = app(Admins::class);
        $model = $admins->model();
        $term = trim((string) $request->get('q'));

        $people = $model::query()
            ->when($term !== '', fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
            ->latest()->limit(min(max((int) ($request->get('limit') ?: 25), 1), 100))->get();

        return Response::structured(['people' => $people->map(fn ($person) => [
            'id' => $person->getKey(),
            'name' => $person->name,
            'email' => $person->email,
            'approved' => $admins->hasApproval($person) ? $person->isApproved() : true,
            'system_admin' => $admins->check($person),
            'joined' => \Sunlit\Foundation\Support\Utc::iso($person->created_at),
        ])->all()]);
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->description('Part of a name or email.'),
            'limit' => $schema->integer()->description('Default 25, at most 100.'),
        ];
    }
}
