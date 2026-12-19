<?php

namespace Sunlit\Foundation\Doctor;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Sunlit\Foundation\Setup\SetupState;
use Throwable;

/**
 * Health checks for an install, run by `php artisan foundation:doctor` (and from a
 * container: `docker exec <app> php artisan foundation:doctor`). Apps add their own
 * checks in a service provider: app(Doctor::class)->check('Monitor running', fn () => ...).
 */
class Doctor
{
    /** @var array<string, Closure(): (bool|string|Result)> */
    private array $checks = [];

    /**
     * A check returns a Result, true (ok), false (fail) or a string (warning with that message).
     *
     * @param  Closure(): (bool|string|Result)  $check
     */
    public function check(string $name, Closure $check): void
    {
        $this->checks[$name] = $check;
    }

    /**
     * @param  list<string>  $except  check names to skip
     * @return array<string, Result>
     */
    public function run(array $except = []): array
    {
        $results = [];

        foreach ($this->builtIn() + $this->checks as $name => $check) {
            if (in_array($name, $except, true)) {
                continue;
            }

            try {
                $outcome = $check();
            } catch (Throwable $e) {
                $outcome = Result::fail($e->getMessage());
            }

            $results[$name] = match (true) {
                $outcome instanceof Result => $outcome,
                $outcome === true => Result::ok(),
                $outcome === false => Result::fail(),
                default => Result::warn((string) $outcome),
            };
        }

        return $results;
    }

    /** @return array<string, Closure(): Result> */
    private function builtIn(): array
    {
        return [
            'Application key' => function () {
                if (config('app.key')) {
                    return Result::ok();
                }

                $generated = rtrim((string) (getenv('APP_DATA_DIR') ?: '/data'), '/').'/app.key';

                return is_file($generated)
                    ? Result::warn("This shell doesn't see the key the server generated in {$generated}. Run commands as: sh vendor/sunlitlabs/foundation/docker/artisan <command>")
                    : Result::fail('APP_KEY is empty: sessions and encryption will fail.');
            },
            'Debug off in production' => fn () => app()->isProduction() && config('app.debug')
                ? Result::fail('APP_DEBUG is on in production: error pages leak secrets.')
                : Result::ok(),
            'Public URL' => function () {
                $url = (string) config('app.url');

                return app()->isProduction() && preg_match('#//(localhost|127\.0\.0\.1)(:|/|$)#', $url)
                    ? Result::warn("APP_URL is {$url}: links in e-mails and notifications will point at localhost.")
                    : Result::ok($url);
            },
            'HTTPS links' => fn () => \Sunlit\Foundation\Support\PublicUrl::check(),
            'Time zone is UTC' => function () {
                $zone = (string) config('app.timezone');

                return strtoupper($zone) === 'UTC'
                    ? Result::ok('UTC')
                    : Result::warn("app.timezone is {$zone}: store and exchange times in UTC (set APP_TIMEZONE=UTC and convert stored times once). README \"Times and timezones\".");
            },
            'Database' => function () {
                DB::connection()->getPdo();

                return Result::ok(DB::connection()->getDriverName());
            },
            'Migrations' => function () {
                $migrator = app('migrator');
                if (! $migrator->repositoryExists()) {
                    return Result::fail('Not migrated: run php artisan migrate.');
                }
                $files = $migrator->getMigrationFiles(array_merge($migrator->paths(), [database_path('migrations')]));
                $pending = array_diff(array_keys($files), $migrator->getRepository()->getRan());

                return $pending === [] ? Result::ok() : Result::warn(count($pending).' pending migration(s).');
            },
            'Storage writable' => fn () => is_writable(storage_path('framework')) && is_writable(storage_path('logs'))
                ? Result::ok()
                : Result::fail('storage/framework or storage/logs is not writable.'),
            'Queue' => function () {
                $connection = (string) config('queue.default');
                if ($connection === 'sync') {
                    return Result::ok('sync (jobs run inline)');
                }
                $failed = app(\Sunlit\Foundation\Queue\FailedJobs::class)->count();
                $where = config('foundation.admin.routes') ? 'Retry or delete them under Admin, Failed jobs.' : 'See php artisan queue:failed.';

                return $failed > 0
                    ? Result::warn("{$connection}: {$failed} failed job(s). {$where}")
                    : Result::ok("{$connection} (a worker must run)");
            },
            'Web push keys' => fn () => match (true) {
                ! config('foundation.push.routes') => Result::ok('not used'),
                filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key')) => Result::ok(),
                default => Result::fail('Push is on but VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY are empty: devices cannot subscribe.'),
            },
            'Switchboard' => fn () => \Sunlit\Foundation\Sms\SwitchboardSetup::doctor(),
            'Notifications table' => fn () => match (true) {
                ! config('foundation.notifications.routes') => Result::ok('not used'),
                Schema::hasTable('notifications') => Result::ok(),
                default => Result::fail('The notification page is on but there is no notifications table. Run php artisan foundation:install --notifications, then migrate.'),
            },
            'MCP OAuth' => fn () => \Sunlit\Foundation\Mcp\McpOAuthDoctor::setup(),
            'MCP OAuth discovery' => fn () => \Sunlit\Foundation\Mcp\McpOAuthDoctor::discovery(),
            'Setup complete' => fn () => match (true) {
                ! app(SetupState::class)->isTracked() => Result::ok('not used'),
                app(SetupState::class)->isComplete() => Result::ok(),
                default => Result::warn('No admin yet: the first account (or /setup) creates one.'),
            },
        ];
    }
}
