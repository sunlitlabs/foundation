<?php

namespace Sunlit\Foundation\Console;

use Illuminate\Console\Command;
use Sunlit\Foundation\Admin\Admins;

/**
 * Grant or remove system admin from the command line: the way in on a fresh install, and the
 * way back in if every admin locked themselves out.
 *   php artisan foundation:admin you@example.test
 *   php artisan foundation:admin you@example.test --revoke
 *   php artisan foundation:admin --list
 */
class AdminCommand extends Command
{
    protected $signature = 'foundation:admin
        {email? : The account to change}
        {--revoke : Remove system admin instead of granting it}
        {--list : List the system admins}';

    protected $description = 'Make an account a system admin (or remove it, or list them)';

    public function handle(Admins $admins): int
    {
        if ($admins->hasResolver()) {
            $this->error('This app decides who is an admin with its own rule (Admins::resolveUsing), so manage admins there.');

            return self::FAILURE;
        }

        $model = $admins->model();

        if ($this->option('list')) {
            $rows = $admins->query($model)->orderBy('email')->get()->map(fn ($u) => [$u->getKey(), $u->name, $u->email])->all();
            $rows === [] ? $this->warn('There are no system admins.') : $this->table(['ID', 'Name', 'Email'], $rows);

            return self::SUCCESS;
        }

        $email = (string) $this->argument('email');

        if ($email === '') {
            $this->error('Give the account email, or --list.');

            return self::FAILURE;
        }

        $user = $model::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("No account uses {$email}. They need to register (or be invited) first.");

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');

        if (! $grant && $admins->isLast($user, $model)) {
            $this->error('That is the last system admin; make someone else an admin first.');

            return self::FAILURE;
        }

        $user->forceFill([$admins->column() => $grant]);

        if ($grant && \Illuminate\Support\Facades\Schema::hasColumn($user->getTable(), 'approved_at')) {
            $user->approved_at ??= now();
        }

        $user->save();

        $this->info($grant ? "{$email} is now a system admin." : "{$email} is no longer a system admin.");

        return self::SUCCESS;
    }
}
