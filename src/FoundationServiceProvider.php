<?php

namespace Sunlit\Foundation;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Console\DoctorCommand;
use Sunlit\Foundation\Console\InstallCommand;
use Sunlit\Foundation\Console\SyncCommand;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Extensions\HookRegistry;
use Sunlit\Foundation\Extensions\SiteExtensionManager;
use Sunlit\Foundation\Http\Middleware\EnsureAdmin;
use Sunlit\Foundation\Http\Middleware\EnsureExtensionEnabled;
use Sunlit\Foundation\Http\Middleware\RedirectToSetup;
use Sunlit\Foundation\Http\Middleware\SecurityHeaders;
use Sunlit\Foundation\Settings\SettingsStore;
use Sunlit\Foundation\Setup\SetupState;
use Sunlit\Foundation\Sms\Sms;
use Sunlit\Foundation\Sms\SmsManager;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Routing\Events\RouteMatched;
use Sunlit\Foundation\Mcp\McpOAuth;

class FoundationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Deep merge, so an app's config/foundation.php only needs the keys it changes.
        if (! ($this->app instanceof \Illuminate\Contracts\Foundation\CachesConfiguration && $this->app->configurationIsCached())) {
            $config = $this->app->make('config');
            $config->set('foundation', self::mergeDeep(require __DIR__.'/../config/foundation.php', (array) $config->get('foundation', [])));
        }

        $this->app->singleton(Admins::class);
        $this->app->singleton(\Sunlit\Foundation\Admin\AdminRoles::class);
        $this->app->singleton(\Sunlit\Foundation\Admin\AdminMenu::class);
        // Scoped: what has been worked out about roles is forgotten after each request and job.
        $this->app->scoped(\Sunlit\Foundation\Admin\AdminRoleState::class);
        $this->app->singleton(\Sunlit\Foundation\Feedback\Feedback::class);
        $this->app->singleton(\Sunlit\Foundation\Feedback\Tickets::class);
        $this->app->singleton(\Sunlit\Foundation\Notifications\NotificationKinds::class);
        $this->app->singleton(SetupState::class);
        $this->app->singleton(\Sunlit\Foundation\Setup\SetupWizard::class);
        // Scoped: forgotten after each request and queued job, so long-running workers never keep stale settings.
        $this->app->scoped(SettingsStore::class);
        $this->app->scoped(\Sunlit\Foundation\Registration\Registration::class);
        $this->app->scoped(\Sunlit\Foundation\Invitations\Invitations::class);
        $this->app->singleton(Doctor::class);
        // Kept for the life of the app, so a tenant limit set in a provider stays.
        $this->app->singleton(\Sunlit\Foundation\Ai\Ai::class);
        $this->app->singleton(SmsManager::class);
        $this->app->singleton(Sms::class);
        // Apps may bind their own subclasses; these only fill the gap.
        $this->app->singletonIf(HookRegistry::class);
        $this->app->singletonIf(SiteExtensionManager::class);

        McpOAuth::configure($this->app->make('config'));
    }

    /**
     * Associative arrays merge key by key; lists (and scalars) from the app replace the default.
     *
     * @param  array<array-key, mixed>  $defaults
     * @param  array<array-key, mixed>  $overrides
     * @return array<array-key, mixed>
     */
    public static function mergeDeep(array $defaults, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            $defaults[$key] = is_array($value) && ! array_is_list($value) && is_array($defaults[$key] ?? null) && ! array_is_list($defaults[$key])
                ? self::mergeDeep($defaults[$key], $value)
                : $value;
        }

        return $defaults;
    }

    public function boot(Router $router): void
    {
        // An app's own gate or alias of the same name wins: never replace what the app defined.
        $gate = (string) config('foundation.admin.gate', 'admin');
        if (! Gate::has($gate)) {
            // "admin" is the app's own admin screens: System Admin and Admin, not Support.
            Gate::define($gate, fn ($user) => $this->app->make(Admins::class)->check($user) || $this->app->make(\Sunlit\Foundation\Admin\AdminRoles::class)->can($user, 'admin'));
        }

        // @can('admin:tickets.reply') and Gate::allows('admin:tickets.reply') ask what the user's admin roles grant.
        Gate::before(function ($user, $ability) {
            if (is_string($ability) && str_starts_with($ability, 'admin:')) {
                return $this->app->make(\Sunlit\Foundation\Admin\AdminRoles::class)->can($user, substr($ability, 6));
            }

            return null;
        });

        $aliases = $router->getMiddleware();
        foreach (['ability' => \Sunlit\Foundation\Http\Middleware\EnsureAbility::class, 'admin' => EnsureAdmin::class, 'foundation.setup' => RedirectToSetup::class, 'foundation.headers' => SecurityHeaders::class, 'foundation.extension' => EnsureExtensionEnabled::class] as $alias => $class) {
            if (! array_key_exists($alias, $aliases)) {
                $router->aliasMiddleware($alias, $class);
            }
        }

        // Through the kernel: it replaces the router's groups with its own when it is built.
        $this->callAfterResolving(\Illuminate\Contracts\Http\Kernel::class, function ($kernel): void {
            if (method_exists($kernel, 'appendMiddlewareToGroup') && isset($kernel->getMiddlewareGroups()['web'])) {
                $kernel->appendMiddlewareToGroup('web', \Sunlit\Foundation\Http\Middleware\MarkOpenedNotifications::class);
                $kernel->appendMiddlewareToGroup('web', \Sunlit\Foundation\Http\Middleware\DetectTimezone::class);
                $kernel->appendMiddlewareToGroup('web', \Sunlit\Foundation\Http\Middleware\AddUpdatingNotice::class);
            }
        });

        // The browser sets foundation_tz from JS, so it is plain text, not encrypted.
        \Illuminate\Cookie\Middleware\EncryptCookies::except(\Sunlit\Foundation\Support\Timezone::COOKIE);

        \Sunlit\Foundation\Settings\SystemSetup::registerDefaults();
        $this->app->booted(fn () => \Sunlit\Foundation\Settings\SystemSetup::apply());

        McpOAuth::configure($this->app->make('config'));
        McpOAuth::boot();
        $this->app->booted(fn () => $this->registerSystemMcp());
        \Sunlit\Foundation\Support\PublicUrl::apply();

        Event::listen(RouteMatched::class, function (RouteMatched $event) {
            $route = $event->route;
            if (McpOAuth::available() && (str_starts_with((string) $route->getName(), 'mcp.oauth.') || str_starts_with((string) $route->getName(), 'passport.') || McpOAuth::isEndpoint($route))) {
                McpOAuth::useCanonicalUrls();
            }
        });

        // boost:install and boost:update leave out what the foundation block already says.
        config(['boost.guidelines.exclude' => array_values(array_unique(array_merge(
            (array) config('boost.guidelines.exclude', []),
            \Sunlit\Foundation\Support\BoostGuidelines::excluded(),
        )))]);

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'foundation');
        if (config('foundation.admin.roles.enabled')) {
            $this->loadMigrationsFrom(__DIR__.'/../database/admin-roles');
        }

        if (config('foundation.ai.enabled')) {
            $this->loadMigrationsFrom(__DIR__.'/../database/ai');
        }

        if (config('foundation.invitations.enabled')) {
            $this->bootInvitations();
        }

        if (config('foundation.feedback.enabled')) {
            $this->bootFeedback();
        }
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'foundation');
        $this->loadRoutesFrom(__DIR__.'/../routes/foundation.php');

        // @foundationTime($at, 'datetime', $zone): the same element as <x-foundation::time>.
        if (! array_key_exists('foundationTime', Blade::getCustomDirectives())) {
            Blade::directive('foundationTime', fn ($expression) => "<?php echo \\Sunlit\\Foundation\\Support\\Time::html({$expression}); ?>");
        }

        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule): void {
            $schedule->command('foundation:feedback-tidy')->dailyAt('03:30')->withoutOverlapping()->runInBackground()
                ->when(fn () => config('foundation.feedback.enabled'));
        });

        // With Switchboard, catch a YES or STOP whose webhook was lost.
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule): void {
            $schedule->command('foundation:switchboard --reconcile')
                ->hourly()
                ->withoutOverlapping()
                ->runInBackground()
                ->when(fn () => \Sunlit\Foundation\Sms\SwitchboardSetup::enabled());
        });

        // With Switchboard, people who agree to texts are shared by name (and forgotten when they stop).
        \Illuminate\Support\Facades\Event::listen(\Sunlit\Foundation\Sms\Events\SmsConsentChanged::class, function ($event): void {
            if (! \Sunlit\Foundation\Sms\SwitchboardSetup::enabled()) {
                return;
            }

            if ($event->consent->isConfirmed()) {
                \Sunlit\Foundation\Sms\Jobs\SyncSwitchboardContact::dispatch($event->consent->phone);
            } elseif ($event->consent->isOptedOut()) {
                \Sunlit\Foundation\Sms\Jobs\SyncSwitchboardContact::dispatch($event->consent->phone, forget: true);
            }
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/foundation.php' => config_path('foundation.php')], 'foundation-config');
            $this->publishes([__DIR__.'/../stubs/migrations/create_settings_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_create_settings_table.php')], 'foundation-migrations');
            $this->publishes([__DIR__.'/../stubs/migrations/create_sms_consents_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_create_sms_consents_table.php')], 'foundation-sms-migrations');
            $this->publishes([__DIR__.'/../stubs/migrations/add_phone_to_users_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_add_phone_to_users_table.php')], 'foundation-sms-user-migrations');
            $this->publishes([__DIR__.'/../stubs/migrations/add_notification_preferences_to_users_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_add_notification_preferences_to_users_table.php')], 'foundation-push-migrations');
            $this->publishes([__DIR__.'/../stubs/migrations/add_is_admin_to_users_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_add_is_admin_to_users_table.php')], 'foundation-admin-migrations');
            $this->publishes([__DIR__.'/../stubs/migrations/add_timezone_to_users_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_add_timezone_to_users_table.php')], 'foundation-timezone-migrations');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/foundation')], 'foundation-views');
            $this->publishes([__DIR__.'/../resources/assets/foundation-time.js' => public_path('vendor/foundation/foundation-time.js')], 'foundation-assets');

            $this->commands([SyncCommand::class, InstallCommand::class, DoctorCommand::class, \Sunlit\Foundation\Console\AdminCommand::class, \Sunlit\Foundation\Console\SwitchboardCommand::class, \Sunlit\Foundation\Console\FeedbackTidyCommand::class]);
        }
    }

    /**
     * Invitations: their table, the Admin link, redeeming one that waited through a sign-in,
     * and sending a text that waited for someone to agree to texts.
     */
    private function bootInvitations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/invitations');

        Event::listen(\Illuminate\Auth\Events\Login::class, function (): void {
            $invitation = \Sunlit\Foundation\Invitations\PendingInvite::get('token');
            $code = \Sunlit\Foundation\Invitations\PendingInvite::get();
            $user = \Illuminate\Support\Facades\Auth::guard()->user();

            if (($invitation === null && $code === null) || ! $user) {
                return;
            }

            if ($url = $this->app->make(\Sunlit\Foundation\Invitations\Invitations::class)->redeem($user)) {
                session()->put('url.intended', $url);
            }
        });

        Event::listen(\Sunlit\Foundation\Sms\Events\SmsConsentChanged::class, function ($event): void {
            if ($event->consent->isConfirmed()) {
                $this->app->make(\Sunlit\Foundation\Invitations\Invitations::class)->sendWaitingTexts($event->consent->phone);
            }
        });
    }

    /** The pieces of feedback that need the app booted: its migrations, the error memory, switches and the Admin link. */
    private function bootFeedback(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/feedback');
        $this->callAfterResolving(\Illuminate\Contracts\Debug\ExceptionHandler::class, fn ($handler) => \Sunlit\Foundation\Feedback\RecentErrors::listen($handler));

        $kinds = $this->app->make(\Sunlit\Foundation\Notifications\NotificationKinds::class);
        $feedback = $this->app->make(\Sunlit\Foundation\Feedback\Feedback::class);
        $forTeam = [\Sunlit\Foundation\Feedback\FeedbackNotification::NEW_TICKET, \Sunlit\Foundation\Feedback\FeedbackNotification::ACTIVITY, \Sunlit\Foundation\Feedback\FeedbackNotification::ASSIGNED, \Sunlit\Foundation\Feedback\FeedbackNotification::MENTION];

        foreach (\Sunlit\Foundation\Feedback\FeedbackNotification::kinds() as $kind => $label) {
            $kinds->register($kind, $label, in_array($kind, $forTeam, true) ? fn ($user) => $feedback->isStaff($user, 'tickets.view') : null);
        }
    }

    /** The system MCP server, the same in every app. Its switch is on Admin → AI access. */
    private function registerSystemMcp(): void
    {
        $path = config('foundation.mcp.system_path');

        if (! $path || ! McpOAuth::available() || ! $this->app->bound(\Laravel\Mcp\Server\Registrar::class) || $this->app->routesAreCached()) {
            return;
        }

        $server = config('foundation.mcp.system_server') ?: \Sunlit\Foundation\Mcp\SystemServer::class;

        \Sunlit\Foundation\Mcp\McpRoutes::server('/'.trim($path, '/'), $server, \Sunlit\Foundation\Mcp\McpSettings::SYSTEM);
        $this->app['router']->getRoutes()->refreshNameLookups();
    }
}
