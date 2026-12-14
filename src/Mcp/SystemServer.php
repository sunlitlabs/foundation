<?php

namespace Sunlit\Foundation\Mcp;

use Laravel\Mcp\Server;
use Sunlit\Foundation\Feedback;

/**
 * The system MCP server at /mcp/system, the same in every app: running the site, for system
 * admins. The app adds its own admin tools in `foundation.mcp.system_tools`.
 */
class SystemServer extends Server
{
    protected string $name = 'System';

    protected string $version = '1.0.0';

    protected string $instructions = <<<'MARKDOWN'
        System administration for this site: health, sign-up settings, people and invitations,
        feedback tickets, and whatever setup tools the app adds. Everything here affects the whole
        site, so say what you are about to change before changing it.
    MARKDOWN;

    protected array $tools = [
        Tools\GetSystemStatus::class,
        Tools\GetSiteSettings::class,
        Tools\UpdateSiteSettings::class,
        Tools\ListPeople::class,
        Tools\ApprovePerson::class,
        Tools\InvitePerson::class,
        Tools\ListInvitations::class,
    ];

    /** Listed only when feedback is on. */
    private const FEEDBACK = [
        Feedback\Mcp\ListTickets::class, Feedback\Mcp\GetTicket::class, Feedback\Mcp\ReplyToTicket::class,
        Feedback\Mcp\AddTicketNote::class, Feedback\Mcp\SetTicketStatus::class, Feedback\Mcp\AssignTicket::class,
        Feedback\Mcp\UpdateTicket::class, Feedback\Mcp\TicketStats::class, Feedback\Mcp\AccountNotes::class,
        Feedback\Mcp\AddPersonNote::class,
    ];

    protected function boot(): void
    {
        $this->name = config('app.name').' (system)';
        $this->tools = [
            ...$this->tools,
            ...(config('foundation.feedback.enabled') ? self::FEEDBACK : []),
            ...(array) config('foundation.mcp.system_tools', []),
        ];
    }
}
