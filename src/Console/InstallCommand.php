<?php

namespace Sunlit\Foundation\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Sunlit\Foundation\Foundation;

/**
 * One-time wiring of an app to the package. Never overwrites a file that exists.
 */
class InstallCommand extends Command
{
    protected $signature = 'foundation:install
        {--name= : Short app name for Docker (user, entrypoint, image); default: the folder name}
        {--config : Publish config/foundation.php (only needed to change defaults; keep only the keys you change)}
        {--docker : Add deploy/Dockerfile, deploy/entrypoint.sh and docker-compose.yml}
        {--settings : Publish the settings table migration}
        {--sms : Publish the sms_consents table and users.phone migrations for text messaging}
        {--notifications : Add the notifications table (the in-app list) and show how to turn on the notification page}
        {--push : Add the service worker, the push.js device controls and the notification_preferences migration}
        {--admin : Publish the users.is_admin migration (apps without a site admin column) and turn on the System pages}
        {--feedback : Turn on feedback (problems, ideas, questions) and show the layout, menu and MCP steps}
        {--mcp-oauth : Publish the Passport tables and keys so Claude can connect to the MCP server with OAuth}
        {--no-dependabot : Skip .github/dependabot.yml}';

    protected $description = 'Wire this app to sunlitlabs/foundation (config, composer hook, Dependabot, optional Docker and settings table)';

    public function handle(Filesystem $files): int
    {
        $name = Str::slug($this->option('name') ?: basename(base_path()));

        if ($this->option('config')) {
            $this->copy($files, Foundation::path('config/foundation.php'), config_path('foundation.php'));
        }

        if ($this->option('settings')) {
            $this->call('vendor:publish', ['--tag' => 'foundation-migrations']);
        }

        if ($this->option('sms')) {
            $this->call('vendor:publish', ['--tag' => 'foundation-sms-migrations']);
            $this->call('vendor:publish', ['--tag' => 'foundation-sms-user-migrations']);
            $this->line('  Set foundation.sms.routes (and foundation.legal.routes) to true in config/foundation.php,');
            $this->line('  and add Sunlit\Foundation\Sms\Concerns\ReceivesTexts to the User model (with "phone" fillable).');
        }

        if ($this->option('notifications')) {
            $this->call('make:notifications-table');
            $this->line("  Set 'notifications' => ['routes' => true] in config/foundation.php and run php artisan migrate.");
            $this->line('  Put <x-foundation::notification-bell /> in the header and, with --push set up, <x-foundation::push-prompt /> once in the layout.');
        }

        if ($this->option('push')) {
            $this->copy($files, Foundation::path('stubs/push/sw.js'), public_path('sw.js'), ['{{name}}' => (string) config('app.name')]);
            $this->copy($files, Foundation::path('stubs/push/push.js'), resource_path('js/push.js'));
            $this->call('vendor:publish', ['--tag' => 'foundation-push-migrations']);
            $this->line('  Then: composer require laravel-notification-channels/webpush, and');
            $this->line('  php artisan vendor:publish --provider="NotificationChannels\WebPush\WebPushServiceProvider" --tag=migrations.');
            $this->line('  Import ./push in resources/js/app.js, set foundation.push.routes to true, and give the User model');
            $this->line('  HasPushSubscriptions + Sunlit\Foundation\Notifications\Concerns\HasNotificationPreferences');
            $this->line('  (cast notification_preferences to array). Notifications extend Sunlit\Foundation\Notifications\AppNotification.');
        }

        if ($this->option('admin')) {
            $this->call('vendor:publish', ['--tag' => 'foundation-admin-migrations']);
            $this->line("  Set 'admin' => ['routes' => true] in config/foundation.php, run php artisan migrate,");
            $this->line('  then php artisan foundation:admin you@example.test. Link route(\'foundation.admin\') from the');
            $this->line("  account menu for @can('admin'), and put <x-foundation::version /> in the sidebar or footer.");
        }

        if ($this->option('feedback')) {
            $this->line("  Set 'feedback' => ['enabled' => true] and 'admin' => ['routes' => true, 'roles' => ['enabled' => true]] in config/foundation.php, then run php artisan migrate.");
            $this->line('  Put <x-foundation::feedback /> once in the layout, <x-foundation::feedback-link>Help and feedback</x-foundation::feedback-link> in the account area above Admin,');
            $this->line('  and ...Foundation::mcpTools() in the MCP server\'s $tools. Badge the Admin entry with <x-foundation::nav-badge :count="fn () => app(\\Sunlit\\Foundation\\Feedback\\Feedback::class)->attentionCount()" />.');
        }

        if ($this->option('mcp-oauth')) {
            if (! class_exists(\Laravel\Passport\Passport::class) || ! class_exists(\Laravel\Mcp\Server::class)) {
                $this->warn('  First: composer require laravel/passport laravel/mcp, then run this again.');
            } else {
                $this->call('vendor:publish', ['--tag' => 'passport-migrations']);
                if (! is_file(\Laravel\Passport\Passport::keyPath('oauth-private.key')) && blank(config('passport.private_key'))) {
                    $this->call('passport:keys');
                }
                $this->line('  Then: set MCP_OAUTH=true in .env and run php artisan migrate.');
                $this->line("  In routes/ai.php: Sunlit\\Foundation\\Foundation::mcp('/mcp', YourServer::class);");
                $this->line('  On the profile page: <x-foundation::connected-apps />. Schedule passport:purge daily.');
                $this->line('  Check with: php artisan foundation:doctor');
            }
        }

        if ($this->option('docker')) {
            $vars = ['{{name}}' => $name, '{{Name}}' => Str::headline($name)];
            $this->copy($files, Foundation::path('stubs/docker/Dockerfile.stub'), base_path('deploy/Dockerfile'), $vars);
            $this->copy($files, Foundation::path('stubs/docker/entrypoint.sh.stub'), base_path('deploy/entrypoint.sh'), $vars);
            $this->copy($files, Foundation::path('stubs/docker/docker-compose.yml.stub'), base_path('docker-compose.yml'), $vars);
            $this->copy($files, Foundation::path('stubs/docker/dockerignore.stub'), base_path('.dockerignore'), $vars);
        }

        if (! $this->option('no-dependabot')) {
            $this->copy($files, Foundation::path('stubs/github/dependabot.yml.stub'), base_path('.github/dependabot.yml'));
        }

        $this->addComposerHook($files);
        $this->call('foundation:sync');

        $this->newLine();
        $this->line('Next: see vendor/sunlitlabs/foundation/README.md ("Adopting in an existing app").');
        $this->line("Tailwind: add './vendor/sunlitlabs/foundation/resources/views/**/*.blade.php' to content, so the package components are styled.");

        return self::SUCCESS;
    }

    /** @param array<string, string> $vars */
    private function copy(Filesystem $files, string $from, string $to, array $vars = []): void
    {
        $label = ltrim(str_replace([base_path(), '\\'], ['', '/'], $to), '/');

        if ($files->exists($to)) {
            $this->line("  skip  {$label} (exists)");

            return;
        }

        $files->ensureDirectoryExists(dirname($to));
        $files->put($to, strtr($files->get($from), $vars));
        $this->line("  <fg=green>add</>   {$label}");
    }

    private function addComposerHook(Filesystem $files): void
    {
        $path = base_path('composer.json');
        $json = json_decode($files->get($path), true);
        $hook = '@php artisan foundation:sync --ansi';
        $scripts = (array) ($json['scripts']['post-update-cmd'] ?? []);

        if (in_array($hook, $scripts, true)) {
            return;
        }

        $json['scripts']['post-update-cmd'] = [...$scripts, $hook];
        $files->put($path, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->line('  <fg=green>add</>   composer.json post-update-cmd: '.$hook);
    }
}
