<?php

namespace Sunlit\Foundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunlit\Foundation\Setup\SetupState;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until setup is complete every request goes to the setup path (health checks, Livewire
 * updates and built assets excepted). Alias: "foundation.setup"; usually appended to the web group.
 */
class RedirectToSetup
{
    public function __construct(private SetupState $state) {}

    public function handle(Request $request, Closure $next): Response
    {
        $path = trim((string) config('foundation.setup.path', 'setup'), '/');
        $except = (array) config('foundation.setup.except', []);

        if ($except !== [] && $request->is(...$except)) {
            return $next($request);
        }

        $onSetup = $request->is($path, $path.'/*');

        if (! $this->state->isComplete()) {
            return $onSetup ? $next($request) : redirect('/'.$path);
        }

        abort_if($onSetup && config('foundation.setup.close_when_complete', false), 404);

        return $next($request);
    }
}
