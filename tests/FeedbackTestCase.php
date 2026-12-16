<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Feedback\Models\Ticket;
use Sunlit\Foundation\Feedback\Tickets;

/**
 * Feedback switched on, with admin levels, the notification table and a fake disk.
 */
abstract class FeedbackTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('foundation.admin.roles.enabled', true);
        $app['config']->set('foundation.feedback.enabled', true);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('filesystems.default', 'local');
        $app['config']->set('mail.default', 'array');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();
        (require __DIR__.'/../database/admin-roles/2026_12_07_000001_create_foundation_admin_roles_tables.php')->up();
        (require __DIR__.'/../database/admin-roles/2026_12_15_000001_add_removed_to_foundation_admin_roles.php')->up();
        (require __DIR__.'/../database/feedback/2026_12_07_000002_create_foundation_feedback_tables.php')->up();

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
    }

    protected function tickets(): Tickets
    {
        return app(Tickets::class);
    }

    protected function roles(): AdminRoles
    {
        return app(AdminRoles::class);
    }

    protected function person(string $name = 'Pat'): User
    {
        return $this->makeUser(['name' => $name]);
    }

    protected function staff(string $name = 'Sam', string $role = 'support'): User
    {
        $user = $this->makeUser(['name' => $name]);
        $this->roles()->assign($user, $role);

        return $user;
    }

    protected function boss(string $name = 'Bo'): User
    {
        return $this->makeUser(['name' => $name, 'is_admin' => true]);
    }

    /** @param  array<string, mixed>  $data */
    protected function open(User $user, array $data = []): Ticket
    {
        return $this->tickets()->open($user, $data + ['type' => 'support', 'body' => 'My printer will not connect. I tried twice.']);
    }
}
