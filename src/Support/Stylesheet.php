<?php

namespace Sunlit\Foundation\Support;

use Illuminate\Http\Response;

/** Serves the package's stylesheets from the app's own origin, which `default-src 'self'` allows. */
class Stylesheet
{
    public static function url(string $name): string
    {
        // Relative, so it stays same-origin behind a proxy; the hash changes with the file.
        return route('foundation.stylesheet', ['name' => $name], false).'?v='.substr(md5_file(self::path($name)), 0, 8);
    }

    public function __invoke(string $name): Response
    {
        return response(file_get_contents(self::path($name)), 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000',
        ]);
    }

    private static function path(string $name): string
    {
        return __DIR__.'/../../resources/assets/foundation-'.$name.'.css';
    }
}
