<?php

namespace Sunlit\Foundation\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunlit\Foundation\Invitations\Invitations;
use Sunlit\Foundation\Registration\Registration;
use Sunlit\Foundation\Registration\RegistrationMode;

#[IsReadOnly]
class GetSiteSettings extends SystemTool
{
    protected string $name = 'get_site_settings';

    protected string $description = 'The site name, who may sign up, and who may invite (Admin → Site).';

    protected string $ability = 'setup.manage';

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->denied($request) ?? Response::structured($this->settings());
    }

    /** @return array<string, mixed> */
    protected function settings(): array
    {
        $registration = app(Registration::class);
        $invitations = app(Invitations::class);

        return [
            'site_name' => $registration->name(),
            'registration_mode' => $registration->managesMode() ? $registration->mode()->value : null,
            'registration_modes' => $registration->managesMode() ? array_map(fn (RegistrationMode $m) => $m->value, $registration->offered()) : [],
            'invitations' => $invitations->enabled()
                ? ['inviters' => $invitations->inviters(), 'limit_per_person' => $invitations->limit(), 'guest_accounts' => $invitations->guestsMayUpgrade()]
                : null,
        ];
    }
}
