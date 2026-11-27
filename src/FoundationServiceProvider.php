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
use Sunlit\Foundation\Http\Middleware\EnsureAdmin;
use Sunlit\Foundation\Http\Middleware\RedirectToSetup;
use Sunlit\Foundation\Http\Middleware\SecurityHeaders;
use Sunlit\Foundation\Settings\SettingsStore;
use Sunlit\Foundation\Setup\SetupState;

class FoundationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/foundation.php', 'foundation');

        $this->app->singleton(Admins::class);
        $this->app->singleton(SetupState::class);
        $this->app->singleton(SettingsStore::class);
        $this->app->singleton(Doctor::class);
    }

    public function boot(Router $router): void
    {
        Gate::define(config('foundation.admin.gate', 'admin'), fn ($user) => $this->app->make(Admins::class)->check($user));

        $router->aliasMiddleware('admin', EnsureAdmin::class);
        $router->aliasMiddleware('foundation.setup', RedirectToSetup::class);
        $router->aliasMiddleware('foundation.headers', SecurityHeaders::class);

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/foundation.php' => config_path('foundation.php')], 'foundation-config');
            $this->publishes([__DIR__.'/../stubs/migrations/create_settings_table.php.stub' => database_path('migrations/'.date('Y_m_d_His').'_create_settings_table.php')], 'foundation-migrations');

            $this->commands([SyncCommand::class, InstallCommand::class, DoctorCommand::class]);
        }
    }
}
