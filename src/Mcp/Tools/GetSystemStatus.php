<?php

namespace Sunlit\Foundation\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Registration\Registration;

#[IsReadOnly]
class GetSystemStatus extends SystemTool
{
    protected string $name = 'get_system_status';

    protected string $description = 'The site name and address, and the health checks (the same as Admin).';

    public function handle(Request $request): Response|ResponseFactory
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        // The discovery check calls this app over HTTP, which can deadlock a single-worker server.
        $checks = collect(app(Doctor::class)->run(except: ['MCP OAuth discovery']))
            ->map(fn ($result, $name) => ['check' => $name, 'status' => $result->status, 'message' => $result->message])
            ->values()->all();

        return Response::structured(['name' => app(Registration::class)->name(), 'url' => config('app.url'), 'checks' => $checks]);
    }
}
