<?php

namespace Sunlit\Foundation\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Mcp\McpOAuth;

/**
 * Base for the built-in system tools. The system address already admits only system admins;
 * each tool also checks the matching admin ability, and a write token for changes.
 */
abstract class SystemTool extends Tool
{
    protected string $ability = 'system.view';

    protected bool $writes = false;

    public function shouldRegister(Request $request): bool
    {
        return $this->denied($request) === null;
    }

    protected function denied(Request $request): ?Response
    {
        $user = $request->user();

        if (! McpOAuth::allowsSystem($user) || ! app(AdminRoles::class)->can($user, $this->ability)) {
            return Response::error('Your role does not allow that.');
        }

        if ($this->writes && ! McpOAuth::tokenCan($user, 'write')) {
            return Response::error('This token is read-only.');
        }

        return null;
    }
}
