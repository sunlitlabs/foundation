<?php

namespace Sunlit\Foundation\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Sunlit\Foundation\Admin\Admins;

class ApprovePerson extends SystemTool
{
    protected string $name = 'approve_person';

    protected string $description = 'Let in an account that is waiting for approval.';

    protected string $ability = 'people.manage';

    protected bool $writes = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $admins = app(Admins::class);
        $person = $admins->model()::query()->find($request->get('id'));

        if ($person === null || ! $admins->hasApproval($person)) {
            return Response::error('There is no account with that id to approve.');
        }

        $person->approve();

        return Response::text("{$person->name} can now sign in.");
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->description('From list_people.')->required()];
    }
}
