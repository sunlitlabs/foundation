<?php

namespace Sunlit\Foundation\Feedback\Mcp;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Feedback\Feedback;
use Sunlit\Foundation\Feedback\Models\Message;
use Sunlit\Foundation\Feedback\Models\Ticket;
use Sunlit\Foundation\Feedback\TicketException;
use Sunlit\Foundation\Mcp\McpOAuth;

/**
 * Base for the feedback MCP tools. Every tool acts as the token's user and is limited to what their
 * admin role allows: a tool is not even listed for someone whose role lacks its ability, and is checked
 * again when called. Tools that change things also need a token with the "write" ability.
 *
 * Add them to the app's MCP server with `Foundation::mcpTools()`.
 */
abstract class FeedbackTool extends Tool
{
    /** What the person's roles must grant. */
    protected string $ability = 'tickets.view';

    /** Whether the tool changes data, which needs a token with the "write" ability. */
    protected bool $writes = false;

    public function shouldRegister(Request $request): bool
    {
        return app(Feedback::class)->enabled() && $this->denied($request) === null;
    }

    /** An error response when this call is not allowed, else null. */
    protected function denied(Request $request): ?Response
    {
        $user = $request->user();

        if ($user === null) {
            return Response::error('Not authenticated.');
        }

        if (! app(AdminRoles::class)->can($user, $this->ability)) {
            return Response::error('Your role does not allow that.');
        }

        if ($this->writes && ! McpOAuth::tokenCan($user, 'write')) {
            return Response::error('This token is read-only.');
        }

        return null;
    }

    /** Run a ticket action, turning "not allowed" and "no such ticket" into plain error responses. */
    protected function run(Request $request, \Closure $action): Response|\Laravel\Mcp\ResponseFactory
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        try {
            return $action($request->user());
        } catch (TicketException $e) {
            return Response::error($e->getMessage());
        }
    }

    protected function find(Request $request): ?Ticket
    {
        return Ticket::withTrashed()->where('number', (int) $request->get('number'))->first();
    }

    /** @return array<string, mixed> */
    protected function ticketData(Ticket $ticket): array
    {
        return [
            'number' => $ticket->number,
            'type' => $ticket->type,
            'status' => $ticket->status,
            'state' => $ticket->state(),
            'priority' => $ticket->priority,
            'subject' => $ticket->subject,
            'tags' => $ticket->tags ?? [],
            'person' => $ticket->submitter?->name,
            'person_id' => $ticket->user_id,
            'assigned_to' => $ticket->assignee?->name,
            'votes' => $ticket->votes_count,
            'opened' => \Sunlit\Foundation\Support\Utc::iso($ticket->created_at),
            'last_activity' => \Sunlit\Foundation\Support\Utc::iso($ticket->last_activity_at),
            'deleted' => $ticket->trashed(),
        ];
    }

    /** @return array<string, mixed> */
    protected function messageData(Message $message): array
    {
        return [
            'id' => $message->id,
            'kind' => $message->kind,
            'from' => $message->author?->name,
            'team' => $message->is_staff,
            'body' => $message->body,
            'event' => $message->data,
            'at' => \Sunlit\Foundation\Support\Utc::iso($message->created_at),
        ];
    }

    protected function missing(): Response
    {
        return Response::error('There is no ticket with that number.');
    }
}
