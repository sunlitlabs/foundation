<?php

namespace Sunlit\Foundation\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunlit\Foundation\Invitations\Invitations;
use Sunlit\Foundation\Invitations\Models\Invitation;

#[IsReadOnly]
class ListInvitations extends SystemTool
{
    protected string $name = 'list_invitations';

    protected string $description = 'Invitations that have not been used yet, newest first.';

    protected string $ability = 'people.manage';

    public function shouldRegister(Request $request): bool
    {
        return app(Invitations::class)->enabled() && parent::shouldRegister($request);
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        return Response::structured(['invitations' => Invitation::query()->usable()->latest('id')->limit(100)->get()
            ->map(fn (Invitation $invitation) => [
                'name' => $invitation->name,
                'email' => $invitation->email,
                'phone' => $invitation->phone,
                'made' => \Sunlit\Foundation\Support\Utc::iso($invitation->created_at),
                'expires' => \Sunlit\Foundation\Support\Utc::iso($invitation->expires_at),
            ])->all()]);
    }
}
