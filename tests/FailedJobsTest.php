<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Doctor\Result;

class FailedJobsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.admin.routes', true);
        $app['config']->set('foundation.admin.roles.enabled', true);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('queue.default', 'database');
        $app['config']->set('queue.failed.driver', 'database-uuids');
        $app['config']->set('queue.failed.database', 'testing');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();
        (require __DIR__.'/../database/admin-roles/2026_12_07_000001_create_foundation_admin_roles_tables.php')->up();
        (require __DIR__.'/../database/admin-roles/2026_12_15_000001_add_removed_to_foundation_admin_roles.php')->up();

        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
    }

    private function failedJob(string $class = 'App\\Jobs\\SendPush'): string
    {
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'pushes',
            'payload' => json_encode(['uuid' => $uuid, 'displayName' => $class, 'attempts' => 3, 'data' => ['secret' => 'payload-secret']]),
            'exception' => "RuntimeException: endpoint said no\n#0 /app/trace-line.php(1)",
            'failed_at' => '2026-12-16 10:00:00',
        ]);

        return $uuid;
    }

    private function person(?string $role): User
    {
        $user = $this->makeUser();
        if ($role !== null) {
            app(AdminRoles::class)->assign($user, $role);
        }

        return $user;
    }

    public function test_the_page_lists_failed_jobs_without_payload_or_trace(): void
    {
        $this->failedJob();

        $this->actingAs($this->person('admin'))->get('/admin/system')
            ->assertOk()
            ->assertSee('App\\Jobs\\SendPush')
            ->assertSee('pushes')
            ->assertSee('Dec 16, 2026, 10:00 AM')
            ->assertSee('RuntimeException: endpoint said no')
            ->assertDontSee('payload-secret')
            ->assertDontSee('trace-line');
    }

    public function test_only_queue_managers_see_or_change_failed_jobs(): void
    {
        $id = $this->failedJob();

        $this->actingAs($this->person('support'))->get('/admin/system')->assertOk()->assertDontSee('SendPush');

        foreach ([$this->person('support'), $this->person(null)] as $user) {
            $this->actingAs($user)->post("/admin/system/failed-jobs/{$id}/retry")->assertNotFound();
            $this->actingAs($user)->post('/admin/system/failed-jobs/retry')->assertNotFound();
            $this->actingAs($user)->delete("/admin/system/failed-jobs/{$id}")->assertNotFound();
            $this->actingAs($user)->delete('/admin/system/failed-jobs')->assertNotFound();
        }

        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_retry_and_delete_one(): void
    {
        $retry = $this->failedJob();
        $delete = $this->failedJob();
        $keep = $this->failedJob();
        $admin = $this->person('admin');

        $this->actingAs($admin)->post("/admin/system/failed-jobs/{$retry}/retry")->assertSessionHas('status');
        $this->assertDatabaseHas('jobs', ['queue' => 'pushes', 'attempts' => 0]);
        $this->actingAs($admin)->delete("/admin/system/failed-jobs/{$delete}")->assertSessionHas('status');

        $this->assertSame([$keep], DB::table('failed_jobs')->pluck('uuid')->all());
        $this->assertDatabaseCount('jobs', 1);
        $this->actingAs($admin)->post("/admin/system/failed-jobs/{$retry}/retry")->assertSessionHasErrors('queue');
    }

    public function test_retry_all_keeps_what_cannot_be_queued_and_clear_all_empties_the_list(): void
    {
        $this->failedJob();
        $this->failedJob();
        $broken = $this->failedJob();
        DB::table('failed_jobs')->where('uuid', $broken)->update(['connection' => 'gone']);
        $admin = $this->person('admin');

        $this->actingAs($admin)->post('/admin/system/failed-jobs/retry')->assertSessionHasErrors('queue');
        $this->assertDatabaseCount('jobs', 2);
        $this->assertSame([$broken], DB::table('failed_jobs')->pluck('uuid')->all());

        $this->actingAs($admin)->delete('/admin/system/failed-jobs')->assertSessionHas('status');
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_the_health_check_reports_failures_without_blaming_the_worker(): void
    {
        $this->failedJob();
        $queue = app(Doctor::class)->run()['Queue'];

        $this->assertSame(Result::WARN, $queue->status);
        $this->assertStringContainsString('1 failed job(s)', $queue->message);
        $this->assertStringNotContainsString('worker', $queue->message);
    }

    public function test_without_a_table_or_on_a_sync_queue_the_page_still_works(): void
    {
        $admin = $this->person('admin');

        config(['queue.default' => 'sync']);
        $this->actingAs($admin)->get('/admin/system')->assertOk()->assertDontSee('Failed jobs');

        Schema::drop('failed_jobs');
        config(['queue.default' => 'database']);
        $this->actingAs($admin)->get('/admin/system')->assertOk()->assertDontSee('Failed jobs');
        $this->assertSame(Result::OK, app(Doctor::class)->run()['Queue']->status);
    }
}
