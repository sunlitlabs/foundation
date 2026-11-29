<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\HasPushSubscriptions;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushServiceProvider;
use Sunlit\Foundation\Doctor\Doctor;
use Sunlit\Foundation\Doctor\Result;
use Sunlit\Foundation\FoundationServiceProvider;
use Sunlit\Foundation\Notifications\AppNotification;
use Sunlit\Foundation\Notifications\Concerns\HasNotificationPreferences;

class PushTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [FoundationServiceProvider::class, WebPushServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('foundation.push.routes', true);
        $app['config']->set('webpush.vapid.public_key', 'pub');
        $app['config']->set('webpush.vapid.private_key', 'priv');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();
        (require __DIR__.'/../stubs/migrations/add_notification_preferences_to_users_table.php.stub')->up();
        (require __DIR__.'/../vendor/laravel-notification-channels/webpush/migrations/create_push_subscriptions_table.php.stub')->up();
    }

    private function user(): PushUser
    {
        return PushUser::query()->create(['name' => 'Ann', 'email' => uniqid().'@example.test', 'password' => 'x']);
    }

    public function test_a_signed_in_user_subscribes_and_unsubscribes_a_device(): void
    {
        $user = $this->user();
        $device = ['endpoint' => 'https://push.example.test/abc', 'keys' => ['auth' => 'a', 'p256dh' => 'p'], 'contentEncoding' => 'aes128gcm'];

        $this->postJson('/push/subscriptions', $device)->assertUnauthorized();

        $this->actingAs($user)->postJson('/push/subscriptions', $device)->assertOk()->assertJson(['subscribed' => true]);
        $this->assertSame(1, $user->pushSubscriptions()->count());

        $this->actingAs($user)->postJson('/push/subscriptions', ['endpoint' => 'http://insecure.example.test'])->assertUnprocessable();

        $this->actingAs($user)->deleteJson('/push/subscriptions', ['endpoint' => $device['endpoint']])->assertOk();
        $this->assertSame(0, $user->pushSubscriptions()->count());
    }

    public function test_notifications_respect_kinds_and_only_push_to_subscribed_users_who_want_it(): void
    {
        $user = $this->user();
        $notification = new Ping;

        $this->assertSame(['database'], $notification->via($user));

        $user->updatePushSubscription('https://push.example.test/1', 'p', 'a');
        $this->assertSame(['database', WebPushChannel::class], $notification->via($user->fresh()));

        $user->setNotificationPreferences(['push' => false]);
        $this->assertSame(['database'], $notification->via($user->fresh()));

        $user->setNotificationPreferences(['pings' => false]);
        $this->assertSame([], $notification->via($user->fresh()));
        $this->assertFalse($user->fresh()->wantsPush(), 'kinds left out keep their value');

        $message = $notification->toWebPush($user, $notification)->toArray();
        $this->assertSame('Ping', $message['title']);
        $this->assertSame(['url' => '/pings'], $message['data']);
    }

    public function test_the_database_copy_has_the_kind_title_body_and_url(): void
    {
        Notification::fake();
        $user = $this->user();
        $user->notify(new Ping);

        Notification::assertSentTo($user, Ping::class, fn (Ping $n) => $n->toArray($user) === ['kind' => 'pings', 'title' => 'Ping', 'body' => 'Pong', 'url' => '/pings']);
    }

    public function test_doctor_fails_when_push_is_on_without_keys(): void
    {
        $this->assertSame(Result::OK, app(Doctor::class)->run()['Web push keys']->status);

        config(['webpush.vapid.private_key' => null]);
        $this->assertSame(Result::FAIL, app(Doctor::class)->run()['Web push keys']->status);
    }
}

class PushUser extends User
{
    use HasNotificationPreferences, HasPushSubscriptions, \Illuminate\Notifications\Notifiable;

    public const NOTIFICATION_KINDS = ['pings', 'push'];

    protected function casts(): array
    {
        return ['notification_preferences' => 'array'];
    }
}

class Ping extends AppNotification
{
    public function kind(): string
    {
        return 'pings';
    }

    public function title(): string
    {
        return 'Ping';
    }

    public function body(): string
    {
        return 'Pong';
    }

    public function url(): string
    {
        return '/pings';
    }
}
