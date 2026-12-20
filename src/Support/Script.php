<?php

namespace Sunlit\Foundation\Support;

use Illuminate\Http\Response;

/** Serves the package's script from the app's own origin, which a strict CSP allows. */
class Script
{
    private const PATH = __DIR__.'/../../resources/assets/foundation-actions.js';

    public static function url(): string
    {
        // Relative, so it stays same-origin behind a proxy; the hash changes with the file.
        return route('foundation.script', [], false).'?v='.substr(md5_file(self::PATH), 0, 8);
    }

    public function __invoke(): Response
    {
        return response(file_get_contents(self::PATH), 200, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000',
        ]);
    }
}
