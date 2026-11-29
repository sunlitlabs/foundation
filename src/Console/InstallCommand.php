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
        {--push : Add the service worker, the push.js device controls and the notification_preferences migration}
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
