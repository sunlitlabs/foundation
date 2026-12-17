<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use NotificationChannels\WebPush\HasPushSubscriptions;
use NotificationChannels\WebPush\WebPushServiceProvider;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Doctor\Result;
use Sunlit\Foundation\FoundationServiceProvider;
use Sunlit\Foundation\Http\Controllers\NotificationController;
use Sunlit\Foundation\Notifications\AppNotification;
use Sunlit\Foundation\Notifications\Concerns\HasNotificationPreferences;
use Sunlit\Foundation\Notifications\Opened;
use Sunlit\Foundation\Notifications\TestNotification;

class NotificationInboxTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [FoundationServiceProvider::class, WebPushServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.notifications.routes', true);
        $app['config']->set('foundation.push.routes', true);
        $app['config']->set('webpush.vapid.public_key', 'pub');
        $app['config']->set('webpush.vapid.private_key', 'priv');
        $app['config']->set('auth.providers.users.model', InboxUser::class);
        $app['config']->set('queue.default', 'sync');
    }

    protected function defineRoutes($router): void
    {
        $router->get('/login', fn () => 'login')->name('login');
        $router->get('/orders/{id}', fn (string $id) => $id === '7' ? 'order '.auth()->user()?->unreadNotifications()->count() : abort(404))->middleware('web');
        $router->get('/bell', fn () => Blade::render('<x-foundation::notification-bell />'))->middleware('web');
        $router->get('/prompt', fn () => Blade::render('<x-foundation::push-prompt />'))->middleware('web');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();
        (require __DIR__.'/../stubs/migrations/add_notification_preferences_to_users_table.php.stub')->up();
        (require __DIR__.'/../vendor/laravel-notification-channels/webpush/migrations/create_push_subscriptions_table.php.stub')->up();

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    private function user(): InboxUser
    {
        return InboxUser::query()->create(['name' => 'Ann', 'email' => uniqid().'@example.test', 'password' => 'x']);
    }

    public function test_the_list_shows_my_notifications_only_and_reading_marks_them_and_goes_to_the_page(): void
    {
        $ann = $this->user();
        $bob = $this->user();
        $ann->notify(new Shipped);
        $bob->notify(new Shipped);

        $this->get('/notifications')->assertRedirect('/login');

        $this->actingAs($ann)->get('/notifications')
            ->assertOk()
            ->assertSee('Order shipped')
            ->assertSee('1 unread')
            ->assertSee('Push notifications on my devices')
            ->assertSee('Order updates');

        $id = $ann->notifications()->first()->id;
        $this->actingAs($bob)->post("/notifications/{$id}/read")->assertNotFound();
        $this->assertNull($ann->notifications()->first()->read_at);

        $this->actingAs($ann)->post("/notifications/{$id}/read")->assertRedirect('/orders/7');
        $this->assertNotNull($ann->notifications()->first()->read_at);

        $this->actingAs($ann)->get('/notifications')->assertSee('all caught up', false);
    }

    public function test_opening_the_page_a_notification_is_about_marks_it_read(): void
    {
        $ann = $this->user();
        $bob = $this->user();
        $ann->notify(new Shipped);
        $bob->notify(new Shipped);

        $this->actingAs($ann)->get('/orders/8')->assertNotFound();
        $this->actingAs($ann)->get('/orders/7', ['Sec-Purpose' => 'prefetch'])->assertOk();
        $this->actingAs($ann)->get('/notifications')->assertOk();
        $this->assertSame(1, $ann->unreadNotifications()->count());

        $this->actingAs($ann)->get('/orders/7?tab=items')->assertOk()->assertSee('order 0');
        $this->assertSame(0, $ann->unreadNotifications()->count());
        $this->assertSame(1, $bob->unreadNotifications()->count());

        config()->set('foundation.notifications.read_on_open', false);
        $this->actingAs($bob)->get('/orders/7')->assertOk();
        $this->assertSame(1, $bob->unreadNotifications()->count());
    }

    public function test_opened_matches_the_path_and_the_query_the_notification_asks_for(): void
    {
        $ann = $this->user();
        $ann->notify(new Shipped);

        $this->assertSame(0, Opened::mark($ann, '/orders'));
        $this->assertSame(0, Opened::mark($ann, '/orders/77'));
        $this->assertSame(1, Opened::mark($ann, 'https://shop.example.test/orders/7/#items'));

        $ann->notifications()->first()->update(['data' => ['url' => '/orders?id=7'], 'read_at' => null]);
        $this->assertSame(0, Opened::mark($ann, '/orders?id=8'));
        $this->assertSame(1, Opened::mark($ann, '/orders?page=2&id=7'));
    }

    public function test_mark_all_read_and_delete(): void
    {
        $ann = $this->user();
        $ann->notify(new Shipped);
        $ann->notify(new Shipped);
        $this->assertSame(2, $ann->unreadNotifications()->count());

        $this->actingAs($ann)->post('/notifications/read-all')->assertSessionHas('status');
        $this->assertSame(0, $ann->unreadNotifications()->count());

        $id = $ann->notifications()->first()->id;
        $this->actingAs($ann)->delete("/notifications/{$id}");
        $this->assertSame(1, $ann->notifications()->count());
    }

    public function test_a_notifications_url_never_sends_people_off_site(): void
    {
        $this->assertSame('/orders/7', NotificationController::safeUrl('/orders/7'));
        $this->assertNull(NotificationController::safeUrl('//evil.example.test/x'));
        $this->assertNull(NotificationController::safeUrl('https://evil.example.test/x'));
        $this->assertNull(NotificationController::safeUrl(''));
    }

    public function test_people_switch_kinds_on_and_off(): void
    {
        $ann = $this->user();

        $this->actingAs($ann)->patch('/notifications/preferences', ['kinds' => ['push' => '1']])->assertSessionHas('status');
        $ann = $ann->fresh();

        $this->assertTrue($ann->wantsNotification('push'));
        $this->assertFalse($ann->wantsNotification('orders'));
        $this->assertSame([], (new Shipped)->via($ann), 'a switched-off kind sends nothing');
    }

    public function test_the_test_button_sends_a_notification_to_the_signed_in_user(): void
    {
        $ann = $this->user();

        $this->actingAs($ann)->post('/notifications/test')->assertSessionHas('status');

        $this->assertSame('Test notification', $ann->notifications()->first()->data['title']);
        $this->assertSame('/notifications', $ann->notifications()->first()->data['url']);
        $this->assertSame('test', (new TestNotification)->kind());
    }

    public function test_the_bell_shows_the_unread_count_and_nothing_to_guests(): void
    {
        $ann = $this->user();
        $this->get('/bell')->assertOk()->assertDontSee('Notifications');

        $this->actingAs($ann)->get('/bell')->assertOk()->assertSee('aria-label="Notifications"', false)->assertDontSee('99+');

        $ann->notify(new Shipped);
        $this->actingAs($ann->fresh())->get('/bell')->assertSee('Notifications, 1 unread', false)->assertSee('/notifications', false);
    }

    public function test_the_prompt_explains_before_the_browser_asks_and_respects_the_switch(): void
    {
        $this->get('/prompt')->assertOk()->assertDontSee('Not now');

        $ann = $this->user();
        $html = $this->actingAs($ann)->get('/prompt')->assertOk()->getContent();
        $this->assertStringContainsString('Not now', $html);
        $this->assertStringContainsString('Turn on', $html);
        $this->assertStringContainsString('ask-notifications.window', $html);
        $this->assertStringNotContainsString('requestPermission', $html, 'the browser prompt only comes from the Turn on button, via push.js');

        $ann->setNotificationPreferences(['push' => false]);
        $this->actingAs($ann->fresh())->get('/prompt')->assertDontSee('Not now');
    }

    public function test_doctor_fails_without_the_notifications_table(): void
    {
        $this->assertSame(Result::OK, app(Doctor::class)->run()['Notifications table']->status);

        Schema::drop('notifications');
        $this->assertSame(Result::FAIL, app(Doctor::class)->run()['Notifications table']->status);
    }
}

class InboxUser extends User
{
    use HasNotificationPreferences, HasPushSubscriptions, Notifiable;

    public const NOTIFICATION_KINDS = ['orders', 'push'];

    protected function casts(): array
    {
        return ['notification_preferences' => 'array', 'is_admin' => 'boolean'];
    }

    public function notificationKindLabels(): array
    {
        return ['orders' => 'Order updates'];
    }
}

class Shipped extends AppNotification
{
    public function kind(): string
    {
        return 'orders';
    }

    public function title(): string
    {
        return 'Order shipped';
    }

    public function body(): string
    {
        return 'It is on the way.';
    }

    public function url(): string
    {
        return '/orders/7';
    }
}
