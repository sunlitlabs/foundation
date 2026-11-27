<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Site administrators
    |--------------------------------------------------------------------------
    |
    | A site admin is decided by a boolean column on the users table (is_admin by
    | default; Haven uses is_super_admin). Apps with another rule (LabMan's role
    | column) call Admins::resolveUsing() in a service provider instead.
    |
    | The "admin" gate and the "admin" middleware alias both use this. Non-admins
    | get deny_status from the middleware: 404 keeps the admin area unadvertised.
    |
    */

    'admin' => [
        'column' => 'is_admin',
        'gate' => 'admin',
        'deny_status' => 404,
    ],

    /*
    |--------------------------------------------------------------------------
    | First-run setup
    |--------------------------------------------------------------------------
    |
    | Until setup is complete, the "foundation.setup" middleware sends every
    | request to the setup path. Complete means "an admin exists" unless the app
    | calls SetupState::completeUsing(). Once true it is remembered forever, so
    | a request racing ahead of setup can never wedge the app.
    |
    */

    'setup' => [
        'path' => 'setup',
        'except' => ['up', 'livewire*', 'build/*', 'storage/*', 'favicon*', 'robots.txt'],
        // After setup, answer 404 on the setup path instead of showing it again.
        'close_when_complete' => false,
        'cache_key' => 'foundation.setup.complete',
    ],

    /*
    |--------------------------------------------------------------------------
    | Settings store
    |--------------------------------------------------------------------------
    |
    | A key/value table for install-wide settings that admins change at
    | runtime (hosted platforms cannot rewrite .env). encoding "json" keeps
    | types (arrays, booleans); "raw" stores plain strings.
    |
    */

    'settings' => [
        'table' => 'settings',
        'key_column' => 'key',
        'value_column' => 'value',
        'encoding' => 'json',
        'timestamps' => true,
        // Laravel cache key for the whole table, or null to only memoise per process.
        'cache_key' => 'foundation.settings',
        'defaults' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Security headers ("foundation.headers" middleware)
    |--------------------------------------------------------------------------
    |
    | csp: null sends no Content-Security-Policy (Vite dev, Livewire and Alpine
    | need a looser one than LabMan's strict default). A route that already set
    | its own policy keeps it.
    |
    */

    'headers' => [
        'csp' => null,
        'frame_options' => 'DENY',
        'referrer_policy' => 'same-origin',
        'content_type_options' => 'nosniff',
    ],

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Foundation::trustProxies($middleware) reads this environment variable:
    | a comma-separated list of addresses/ranges, or "*" for any.
    |
    */

    'proxies' => [
        'env' => 'TRUSTED_PROXIES',
    ],

];
