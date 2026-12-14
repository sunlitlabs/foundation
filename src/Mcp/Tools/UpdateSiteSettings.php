<?php

namespace Sunlit\Foundation\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Sunlit\Foundation\Invitations\Invitations;
use Sunlit\Foundation\Registration\Registration;
use Sunlit\Foundation\Registration\RegistrationMode;

class UpdateSiteSettings extends GetSiteSettings
{
    protected string $name = 'update_site_settings';

    protected string $description = 'Change the site name, the sign-up mode or who may invite. Send only what should change.';

    protected bool $writes = true;

    public function handle(Request $request): Response|ResponseFactory
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $registration = app(Registration::class);
        $invitations = app(Invitations::class);

        // Check everything before changing anything.
        $mode = null;
        if ($request->get('registration_mode') !== null) {
            $mode = RegistrationMode::tryFrom((string) $request->get('registration_mode'));
            if (! $registration->managesMode() || $mode === null || ! in_array($mode, $registration->offered(), true)) {
                return Response::error('That sign-up mode is not offered here. See get_site_settings.');
            }
        }

        $inviters = $request->get('inviters');
        if ($inviters !== null && (! $invitations->enabled() || ! in_array($inviters, [Invitations::ADMINS, Invitations::MEMBERS], true))) {
            return Response::error('inviters must be "admins" or "members".');
        }

        if ($mode !== null) {
            $registration->setMode($mode);
        }
        if ($inviters !== null) {
            $invitations->setInviters($inviters);
        }
        if ($invitations->enabled() && $request->get('limit_per_person') !== null) {
            $invitations->setLimit(max(0, min(1000, (int) $request->get('limit_per_person'))));
        }
        if ($invitations->enabled() && $request->get('guest_accounts') !== null) {
            $invitations->setGuestsMayUpgrade((bool) $request->get('guest_accounts'));
        }
        if (filled($request->get('site_name')) && $registration->managesName()) {
            $registration->setName(mb_substr(trim((string) $request->get('site_name')), 0, 80));
        }

        return Response::structured($this->settings());
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'site_name' => $schema->string(),
            'registration_mode' => $schema->string()->description('One of registration_modes from get_site_settings.'),
            'inviters' => $schema->string()->description('admins or members.'),
            'limit_per_person' => $schema->integer()->description('Accounts each member may bring in; 0 for no limit.'),
            'guest_accounts' => $schema->boolean()->description('Whether a personal link may become an account.'),
        ];
    }
}
