<?php

namespace Sunlit\Foundation\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Sunlit\Foundation\Invitations\InvitationException;
use Sunlit\Foundation\Invitations\Invitations;

class InvitePerson extends SystemTool
{
    protected string $name = 'invite_person';

    protected string $description = 'Make an invitation to this site and send it by email and/or text. Returns the link to share.';

    protected string $ability = 'people.manage';

    protected bool $writes = true;

    public function shouldRegister(Request $request): bool
    {
        return app(Invitations::class)->enabled() && parent::shouldRegister($request);
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $invitations = app(Invitations::class);

        if ($request->get('email') !== null && ! filter_var($request->get('email'), FILTER_VALIDATE_EMAIL)) {
            return Response::error('That is not an email address.');
        }

        try {
            $invitation = $invitations->create($request->user(), [
                'name' => $request->get('name'), 'email' => $request->get('email'), 'phone' => $request->get('phone'),
            ]);
        } catch (InvitationException $e) {
            return Response::error($e->getMessage());
        }

        return Response::structured(['link' => $invitation->url(), 'sent' => $invitations->send($invitation)]);
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string(),
            'email' => $schema->string()->description('Send the link here.'),
            'phone' => $schema->string()->description('Text the link here. A number that has not agreed to texts is asked first.'),
        ];
    }
}
