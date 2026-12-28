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

        // The Admin area: an Admin page (versions, health checks, links to the app's
        // own admin screens) and People (roles, and who is a system admin). Off until turned on.
        'routes' => false,
        'path' => 'admin/system',
        // false hides the People card on the Admin page (for an app that links
        // its own users page there); /admin/system/users still works.
        'users_link' => true,
        // Null uses the "users" auth provider's model.
        'user_model' => null,
        // The Admin area draws itself (menu, header, phone drawer), the same in every app. It loads the
        // app's own compiled styles and scripts: the Vite entry points to include.
        'assets' => ['resources/css/app.css', 'resources/js/app.js'],
        // Where "Back to the app" goes: a route name or a path. Null tries "dashboard", then "/".
        'home' => null,
        // Admin > Setup: keys and connections (Switchboard, Twilio, push) set on a page instead of
        // in the environment. A saved value wins; blank falls back to the environment.
        'setup_page' => true,
        // Admin > Site: the site name and who may sign up, on one page. Shows only when
        // foundation.setup.site_name_key or foundation.setup.registration.key is set.
        'site_page' => true,

        // Levels of admin: System Admin (everything), Admin (most things) and Support (tickets), as a
        // tree an app can extend (AdminRoles::define()) and admins can add to on the Roles page.
        // Off, there is one level: whoever Admins says is a system admin can do everything.
        // On, the package loads its own migrations (two small tables), so run php artisan migrate.
        'roles' => [
            'enabled' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Version readout
    |--------------------------------------------------------------------------
    |
    | <x-foundation::version /> and the System page show this when set (a Docker
    | build arg or the deploy sets APP_VERSION), else branch@commit read from the
    | git checkout, else the commit Composer recorded when vendor/ was installed.
    |
    */

    'version' => [
        'app' => env('APP_VERSION'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Package screens
    |--------------------------------------------------------------------------
    |
    | The System, users and setup pages use the app's own components when it has
    | them (x-card, x-page-header, x-text-input, x-primary-button, x-badge). Set
    | --foundation-accent in the app's CSS for selected states and step numbers.
    |
    */

    // With an https APP_URL, build every link (pages, Vite assets, mail) from it, so a proxy that
    // forwards plain http (TRUSTED_PROXIES unset) can't produce http:// CSS links browsers block.
    'url' => [
        'force_app_url' => (bool) env('FOUNDATION_FORCE_APP_URL', true),
    ],

    'ui' => [
        // Width and padding inside the app layout. Apps whose layout pads content: 'max-w-5xl'.
        'page_class' => 'mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8',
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

        // The package's setup page at "path": creates the first account as a system admin
        // (through Admins), saves the answers below, runs the app's SetupWizard sections and
        // signs in. Off by default, so apps with their own /setup route keep it.
        'routes' => false,
        // Blade layout component (Breeze's guest-layout), else the package's plain layout.
        'layout' => 'guest-layout',
        // Where to go afterwards: a route name or a path.
        'redirect' => 'dashboard',
        // SettingsStore key for "Site name"; null leaves the question out.
        'site_name_key' => null,
        'registration' => [
            // SettingsStore key for "Who can sign up?"; null leaves the question out.
            'key' => null,
            // RegistrationMode values to offer; null offers them all.
            'modes' => null,
            // Preselected mode; null uses RegistrationMode::default() (invite only).
            'default' => null,
        ],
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
    | Updating notice
    |--------------------------------------------------------------------------
    |
    | Every HTML page of the web group gets a small script: while the app is being
    | redeployed (502, 503, 504 or no answer) it shows "Updating, reconnecting"
    | instead of Livewire's error modal, and takes it away once health_path
    | answers. The page is not reloaded.
    |
    */

    'updating' => [
        'enabled' => true,
        'health_path' => '/up',
        'message' => 'Updating, reconnecting…',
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

    /*
    |--------------------------------------------------------------------------
    | Text messages (Sunlit\Foundation\Sms\Sms)
    |--------------------------------------------------------------------------
    |
    | Double opt-in texting. Nothing is sent to a number until its owner
    | replies YES (or taps the link in the request). STOP always wins. Drivers:
    | "log" (default, nothing leaves the app), "twilio", "gateway" (free
    | carrier email-to-text; confirm by link only). Add more with
    | app(SmsManager::class)->extend().
    |
    | (Web push is configured under 'push' below.)
    |
    | routes: true registers POST /sms/inbound (point the provider's incoming
    | message webhook here) and GET/POST /sms/confirm/{token}. Needs the
    | sms_consents table: php artisan foundation:install --sms.
    |
    */

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'routes' => false,
        'path' => 'sms',
        'table' => 'sms_consents',
        // Defaults to app.name. Shown at the start of every text and on the legal pages.
        'program' => env('SMS_PROGRAM_NAME'),
        // Named in the opt-in box, the confirmation text and the legal pages. List every kind of
        // text the app sends (carriers compare it with the A2P campaign's samples).
        'purpose' => 'account notices, reminders and sign-in verification codes',
        'frequency' => 'Message frequency varies.',
        // The company the A2P campaign is registered to. When set, every text and opt-in page names
        // "{program} by {brand}" (Haven by Sunlit Labs) so they match the registered brand.
        'brand' => env('SMS_BRAND_NAME'),
        // Add "Terms: <url>" to the opt-in text. Null (default) = only with Switchboard.
        'terms_in_request' => null,
        // System > Texting (needs admin.routes): send a test text and check that replies come back.
        'admin_page' => true,
        'admin_path' => 'admin/system/texting',
        // HELP replies point here; defaults to legal.contact_email, then app.url.
        'contact' => env('SMS_CONTACT'),
        'resend_after_seconds' => 60,

        'twilio' => [
            'sid' => env('TWILIO_SID'),
            'token' => env('TWILIO_TOKEN'),
            // Preferred: the Messaging Service that carries the A2P 10DLC campaign.
            'messaging_service_sid' => env('TWILIO_MESSAGING_SERVICE_SID'),
            'from' => env('TWILIO_FROM'),
            'verify_signature' => true,
        ],

        // SMS_DRIVER=switchboard: texts go through a Switchboard install (the homelab's shared
        // messaging service) instead of a messaging service of the app's own. The opt-in box,
        // confirmation page, terms and privacy policy stay the app's; people never see Switchboard.
        // Point the app's callback URL in Switchboard at POST {APP_URL}/sms/inbound.
        'switchboard' => [
            'url' => env('SWITCHBOARD_URL'),
            // This app's client token, and the secret Switchboard signs its webhooks with.
            'token' => env('SWITCHBOARD_TOKEN'),
            'callback_secret' => env('SWITCHBOARD_CALLBACK_SECRET'),
            'timeout' => 10,
            // With Sms::onReply() handlers, how long after a text replies from that number are
            // routed to the app.
            'listen_ttl_seconds' => 172800,
            // What the app tells Switchboard about someone who agreed to texts, so its inbox shows
            // a name instead of a bare number. One way: Switchboard never sends contacts back.
            // Add 'email' only if the app's privacy policy says so.
            'contact_fields' => ['name'],
        ],

        'log' => [
            // Lets you try replies locally: curl -H "X-Sms-Secret: ..." -d From=... -d Body=YES
            'inbound_secret' => env('SMS_LOG_INBOUND_SECRET'),
        ],

        'keywords' => [
            'confirm' => ['YES', 'Y', 'START', 'UNSTOP', 'JOIN'],
            'stop' => ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'OPTOUT', 'REVOKE'],
            'help' => ['HELP', 'INFO'],
        ],

        // Placeholders: :program :purpose :contact, plus :inviter and :confirm where noted.
        'messages' => [
            'disclosure' => 'By checking this box, you agree to receive text messages from :program about :purpose at the number provided. You will get a text to confirm. Message frequency varies. Message and data rates may apply. Reply HELP for help or STOP to opt out at any time. Consent is not a condition of using :program.',
            // Added to the disclosure when texts go through Switchboard, which is shown a name beside the number.
            'disclosure_shared' => 'Your name and number are shared with the messaging service that delivers our texts.',
            'terms_line' => 'Terms: :terms',
            // The System > Texting test.
            'selftest_out' => ':program: Test text. If you can read this, texting out works. Reply TEST to check that replies come back.',
            'selftest_reply' => ':program: Got your TEST reply. Texting works both ways.',
            'request' => ':program: Please confirm you want texts about :purpose. :confirm Msg frequency varies. Msg & data rates may apply. Reply HELP for help, STOP to opt out.',
            // Someone else added this number. :inviter is their name.
            'invite' => ':program: :inviter added this number to get texts about :purpose. Nothing more will be sent unless you agree. :confirm Msg & data rates may apply. Reply STOP to opt out.',
            'confirm_reply_or_link' => 'Reply YES to agree, or confirm at :link',
            'confirm_reply' => 'Reply YES to agree.',
            'confirm_link' => 'To agree, open :link',
            'welcome' => ':program: You are signed up for texts about :purpose. Msg frequency varies. Msg & data rates may apply. Reply HELP for help, STOP to opt out.',
            'already' => ':program: You are already signed up. Reply STOP to opt out.',
            'help' => ':program: texts about :purpose. Help: :contact. Msg & data rates may apply. Reply STOP to opt out.',
            'restart' => 'You replied STOP, so no texts can be sent. To turn them back on, text START to the number that texted you.',
            'stopped' => ':program: You are unsubscribed and will get no more texts. Reply START to sign up again.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Privacy policy and SMS terms
    |--------------------------------------------------------------------------
    |
    | routes: true serves a generic privacy policy at /privacy and SMS terms at
    | /sms-terms (route names foundation.privacy, foundation.sms-terms). Fill in
    | the company and contact. To change the wording, publish the views:
    | php artisan vendor:publish --tag=foundation-views. layout is a Blade
    | component name wrapping the page.
    |
    */

    'legal' => [
        'routes' => false,
        'company' => env('LEGAL_COMPANY'),
        'contact_email' => env('LEGAL_CONTACT_EMAIL'),
        'mailing_address' => env('LEGAL_MAILING_ADDRESS'),
        'effective' => '2026-11-28',
        // e.g. "the State of Ohio, United States"
        'jurisdiction' => env('LEGAL_JURISDICTION'),
        'privacy_path' => 'privacy',
        'sms_terms_path' => 'sms-terms',
        'layout' => 'foundation::layout',
    ],

    /*
    |--------------------------------------------------------------------------
    | Web push
    |--------------------------------------------------------------------------
    |
    | Browser push notifications on laravel-notification-channels/webpush.
    | routes: true registers POST/DELETE /push/subscriptions (route names
    | push.subscribe / push.unsubscribe) for the signed-in user's devices.
    | Set up with php artisan foundation:install --push. VAPID keys come from
    | VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY (the Docker entrypoint generates
    | them with fdn_vapid_keys). icon is used by Notifications\AppNotification.
    |
    */

    'push' => [
        'routes' => false,
        'path' => 'push/subscriptions',
        'icon' => '/icon.svg',
    ],

    /*
    |--------------------------------------------------------------------------
    | Notification inbox
    |--------------------------------------------------------------------------
    |
    | routes: true adds a signed-in user's notification page (the in-app list from
    | Notifications\AppNotification, mark read, clear, per-kind switches, this device's
    | push controls and a test button) at /notifications, plus POST /notifications/test.
    | <x-foundation::notification-bell /> is the link with an unread count. Needs the
    | notifications table: php artisan foundation:install --notifications.
    | layout: a component name, or null to use the admin/MCP layout resolution.
    |
    */

    'notifications' => [
        'routes' => false,
        'path' => 'notifications',
        'layout' => null,
        'per_page' => 20,
        // Opening the page a notification links to marks it read.
        'read_on_open' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP servers and OAuth (connect from Claude)
    |--------------------------------------------------------------------------
    |
    | Two addresses, switched on and off on Admin → AI access (never in .env):
    |
    |   personal  Foundation::mcp('/mcp', Server::class) in routes/ai.php. The app's
    |             normal features, each person as themselves.
    |   system    /mcp/system, registered by the package. Running the site: system
    |             admins only. The app adds its admin tools in 'system_tools'.
    |
    | Both accept personal access tokens (Sanctum) and, while sign-in is on, OAuth 2.1
    | from laravel/passport, so the app can be added as a custom connector in Claude:
    | discovery documents (RFC 9728 / RFC 8414), dynamic client registration (RFC 7591),
    | authorization code + PKCE (S256 only), and a consent screen behind the app's own
    | login. Signing keys are made on first use when there are none.
    |
    | Discovery and OAuth URLs are always built from APP_URL, never from the
    | incoming request, so a TLS-terminating proxy can't turn them into http.
    |
    */

    'mcp' => [
        // Where a fresh install starts. After that the switches on Admin → AI access win.
        'defaults' => [
            'personal' => false,
            'system' => true,
            'oauth' => true,
        ],
        // The system server's address (null to leave it out) and the app's admin tool classes.
        'system_path' => 'mcp/system',
        'system_tools' => [],
        // A subclass of Mcp\SystemServer to serve instead of it, for an app whose admin tools
        // are built at run time or that has to leave a built-in tool out. Null for the built-in one.
        'system_server' => null,
        // System admin > AI access: the server address, the admin's tokens and how to connect
        // Claude, ChatGPT, Cursor and other agents. Needs foundation.admin.routes. Set false when
        // the app offers this elsewhere (for example <x-foundation::mcp-connect /> on the profile).
        'admin_page' => true,
        'admin_page_path' => 'admin/system/ai',
        // The public MCP address shown to people; null means APP_URL plus the path given to Foundation::mcp().
        'url' => null,
        // Guards tried in order on the MCP endpoint. "sanctum" keeps personal
        // access tokens working. With oauth on, oauth_guard is added after them.
        'guards' => ['sanctum'],
        // A guard with the passport driver. Foundation defines it when auth.guards has none by this name.
        'oauth_guard' => 'api',
        'user_provider' => 'users',
        'access_token_minutes' => 60,
        'refresh_token_days' => 30,
        // https redirect URIs are accepted for these hosts: '*' for any, or a list
        // such as ['claude.ai', 'claude.com']. http is only accepted for loopback
        // addresses (localhost, 127.0.0.1, [::1]), for desktop clients that listen locally.
        'redirect_hosts' => ['*'],
        // Requests per minute per IP (the MCP endpoint counts per user).
        'throttle' => [
            'mcp' => 120,
            'register' => 10,
            'token' => 30,
            'authorize' => 60,
        ],
        // Blade layout components for the consent and admin screens (Breeze names).
        // When a component doesn't exist, the package's own plain layout is used.
        'guest_layout' => 'guest-layout',
        'app_layout' => 'app-layout',
        'connections_path' => 'connected-apps',
        'admin_path' => 'admin/connected-apps',

        // Personal access tokens (Sanctum) made on the profile page with <x-foundation::access-tokens />.
        // routes: true registers POST /access-tokens and DELETE /access-tokens/{id} (web + auth).
        'tokens' => [
            'routes' => false,
            'path' => 'access-tokens',
            'read_abilities' => ['read'],
            'write_abilities' => ['read', 'write'],
        ],
    ],


    /*
    |--------------------------------------------------------------------------
    | Feedback: problems, ideas and questions
    |--------------------------------------------------------------------------
    |
    | One place for bug reports, feature requests and support requests, answered by the people who
    | hold a support role (see admin.roles). Off until enabled; turning it on loads the package's own
    | migrations (run php artisan migrate). Put <x-foundation::feedback /> once in the app layout (it
    | holds the "send feedback" window and quietly keeps a short list of recent errors, so a report
    | can say what went wrong), and link <x-foundation::feedback-link /> from the menu.
    |
    | Types, statuses and priorities are config, not code: an app adds a status or renames one here and
    | nothing else changes. A status belongs to a *state* that the queue understands:
    |   open      the team owes an answer (these are the ones counted on the Admin badge)
    |   pending   waiting on the person
    |   tracked   accepted and being worked on or planned
    |   resolved  done, may still be reopened
    |   closed    finished
    |
    */

    'feedback' => [
        'enabled' => false,
        'path' => 'feedback',
        'admin_path' => 'admin/feedback',
        // Blade layout component for people's own tickets; null uses foundation.mcp.app_layout (the Admin screens use the Admin shell).
        'layout' => null,

        'types' => [
            'bug' => [
                'label' => 'Problem',
                'plural' => 'Problems',
                'prompt' => 'What happened?',
                'placeholder' => 'Tell us what went wrong, in your own words.',
                'help' => 'Something is broken or not working as it should.',
                'statuses' => ['new', 'confirmed', 'in_progress', 'waiting', 'fixed', 'cant_reproduce', 'wont_fix', 'duplicate', 'closed'],
                'initial' => 'new',
                'reopen' => 'new',
                'waiting' => 'waiting',
                'resolve' => 'fixed',
                'close' => 'closed',
                // Ask for what they expected, and capture the page, browser, recent errors and a screenshot.
                'expected' => true,
                'diagnostics' => true,
                'public' => false,
            ],
            'feature' => [
                'label' => 'Idea',
                'plural' => 'Ideas',
                'prompt' => 'What would you like?',
                'placeholder' => 'Describe the idea and what it would help you do.',
                'help' => 'Something new you would like the app to do.',
                'statuses' => ['review', 'planned', 'in_progress', 'waiting', 'shipped', 'declined', 'duplicate', 'closed'],
                'initial' => 'review',
                'reopen' => 'review',
                'waiting' => 'waiting',
                'resolve' => 'shipped',
                'close' => 'closed',
                'expected' => false,
                'diagnostics' => false,
                // Shown on the ideas board for everyone to see, vote on and comment on.
                'public' => true,
            ],
            'support' => [
                'label' => 'Question',
                'plural' => 'Questions',
                'prompt' => 'How can we help?',
                'placeholder' => 'Ask your question or describe what you need.',
                'help' => 'You need help, or something is unclear.',
                'statuses' => ['open', 'waiting', 'resolved', 'closed'],
                'initial' => 'open',
                'reopen' => 'open',
                'waiting' => 'waiting',
                'resolve' => 'resolved',
                'close' => 'closed',
                'expected' => false,
                'diagnostics' => true,
                'public' => false,
            ],
        ],

        'statuses' => [
            'new' => ['label' => 'New', 'state' => 'open'],
            'open' => ['label' => 'Open', 'state' => 'open'],
            'review' => ['label' => 'Under review', 'state' => 'open'],
            'confirmed' => ['label' => 'Confirmed', 'state' => 'tracked'],
            'planned' => ['label' => 'Planned', 'state' => 'tracked'],
            'in_progress' => ['label' => 'In progress', 'state' => 'tracked'],
            'waiting' => ['label' => 'Waiting for a reply', 'state' => 'pending'],
            'fixed' => ['label' => 'Fixed', 'state' => 'resolved'],
            'shipped' => ['label' => 'Shipped', 'state' => 'resolved'],
            'resolved' => ['label' => 'Resolved', 'state' => 'resolved'],
            'closed' => ['label' => 'Closed', 'state' => 'closed'],
            'cant_reproduce' => ['label' => "Can't reproduce", 'state' => 'closed'],
            'wont_fix' => ['label' => "Won't fix", 'state' => 'closed'],
            'declined' => ['label' => 'Declined', 'state' => 'closed'],
            'duplicate' => ['label' => 'Duplicate', 'state' => 'closed'],
        ],

        'priorities' => ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'],

        // Optional topics offered when someone asks a question or reports a problem, per type:
        // ['support' => ['Account', 'Billing', 'How do I…']]. Empty means the question is not asked.
        'categories' => [],

        // Links shown before someone sends a question, so a quick answer can save them the wait:
        // [['label' => 'Getting started', 'url' => '/help']].
        'help_links' => [],

        'ideas' => [
            // The ideas board: everyone signed in can read public ideas, vote and comment.
            'enabled' => true,
            // A new idea is public unless its author (or staff) keeps it private.
            'public_by_default' => true,
            'voting' => true,
            'comments' => true,
        ],

        'widget' => [
            // Offer a screenshot with problem reports (the page as the person saw it, with passwords hidden).
            'screenshot' => true,
            // A floating button on every page that has <x-foundation::feedback />. Off: link it from the menu.
            'floating' => false,
            // The name of the Alpine/JS event that opens the window: window.dispatchEvent(new CustomEvent('open-feedback', { detail: { type: 'bug' } })).
        ],

        'attachments' => [
            // null uses the app's default filesystem disk. Files are always served through the app, to people who may see the ticket.
            'disk' => null,
            'max_kb' => 8192,
            'max_files' => 5,
            'extensions' => ['png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf', 'txt', 'log', 'csv', 'json'],
        ],

        // Tickets one person may open: a guard against floods and runaway scripts.
        'limits' => ['per_hour' => 10, 'per_day' => 40],

        'retention' => [
            // Screenshots and technical details go this many days after a ticket closes (the words stay).
            'diagnostics_days' => 90,
            // Tickets that people or staff deleted are removed for good after this many days.
            'purge_deleted_days' => 180,
            // Resolved tickets and ones waiting on the person close themselves after this many quiet days (0 = never).
            'auto_close_days' => 14,
        ],

        'notify' => [
            // Also e-mail replies to the person: true, false, or null for "when the app sends real mail".
            'mail' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Invitations
    |--------------------------------------------------------------------------
    |
    | Single-use links that bring people in (/invite/{token}), a member "Invite someone" page,
    | Admin > Invitations, and the settings on Admin > Site. `inviters` ("admins" or "members")
    | and `limit` (accounts per person, 0 = no limit) are the defaults until an admin saves
    | them. `guests` marks an app with personal links people can turn into accounts. The app's
    | register page uses Invitations\Signup.
    |
    */

    'invitations' => [
        'enabled' => false,
        'path' => 'invite',
        'mine_path' => 'invitations',
        'expires_days' => 14,
        'inviters' => 'admins',
        'limit' => 0,
        'guests' => false,
        'guest_accounts' => true,
        // The route people land on when their invitation leads nowhere in particular.
        'home' => 'dashboard',
        // One landing page for every link and one "Invite someone" form (README "Invitations").
        // Off: links go straight to sign-up, login or joining.
        'one_flow' => false,
        // The app's hooks: a class extending Invitations\InviteRules.
        'rules' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Claude Code guidance
    |--------------------------------------------------------------------------
    |
    | trim_boost cuts the Laravel Boost guideline sections that the foundation
    | block in CLAUDE.md replaces, on foundation:sync and boost:update. An app
    | keeps one by overriding it in .ai/guidelines, or all of them with false.
    |
    */

    'claude' => [
        'trim_boost' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | AI
    |--------------------------------------------------------------------------
    |
    | Off until 'enabled'. An admin then saves provider keys, picks the provider
    | and model and sets monthly limits on Admin > AI providers (needs the settings
    | table and `php artisan migrate`). App code asks through Ai\Ai (README "AI").
    |
    */

    'ai' => [
        'enabled' => false,
        'path' => 'admin/system/ai-providers',
        // Seconds to wait for an answer. Queue jobs that ask need a longer job timeout.
        'timeout' => 120,
        // The most a reply may be, thinking included, unless a call says otherwise.
        'max_output_tokens' => 4096,

        // Suggested models and their USD price per million tokens, checked 2026-12-28. An admin may
        // type another model ID and its price. 'over' => [input tokens, input price, output price]
        // is the price of a longer request.
        'models' => [
            'anthropic' => [
                'claude-sonnet-5-6' => ['label' => 'Claude Sonnet 5.6', 'input' => 2, 'output' => 10],
                'claude-haiku-5-5' => ['label' => 'Claude Haiku 5.5', 'input' => 0.10, 'output' => 0.50, 'over' => [100000, 0.50, 2.50]],
                'claude-opus-5-6' => ['label' => 'Claude Opus 5.6', 'input' => 4, 'output' => 20],
            ],
            'openai' => [
                'gpt-6.2-sol' => ['label' => 'GPT-6.2 Sol', 'input' => 2, 'output' => 10, 'over' => [272000, 4, 15]],
                'gpt-6-luna' => ['label' => 'GPT-6 Luna', 'input' => 0.10, 'output' => 0.50, 'over' => [272000, 0.20, 0.75]],
                'gpt-6.3-astra' => ['label' => 'GPT-6.3 Astra', 'input' => 8, 'output' => 40, 'over' => [272000, 16, 60]],
            ],
            'gemini' => [
                'gemini-3.8-flash' => ['label' => 'Gemini 3.8 Flash', 'input' => 1.50, 'output' => 7.50],
                'gemini-3.5-flash-lite' => ['label' => 'Gemini 3.5 Flash-Lite', 'input' => 0.30, 'output' => 2.50],
                'gemini-helium' => ['label' => 'Gemini Helium', 'input' => 1.50, 'output' => 7.50],
            ],
        ],

        // Defaults until an admin saves others. Monthly limits (calendar month, UTC) are off
        // until set: null. Costs are USD.
        'limits' => [
            'total_cost' => null,
            'person_requests' => null,
            'person_cost' => null,
            'tenant_requests' => null,
            'tenant_cost' => null,
            'person_per_minute' => 10,
            'total_per_minute' => 60,
            'max_file_mb' => 10,
            'max_request_mb' => 14,
            'max_files' => 5,
            'max_pages' => 100,
            'max_prompt_chars' => 200000,
        ],
    ],

];
