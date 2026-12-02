<?php

namespace Sunlit\Foundation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Illuminate\Contracts\View\View;
use Sunlit\Foundation\Mcp\McpOAuth;
use Sunlit\Foundation\Notifications\TestNotification;

/**
 * A signed-in user's notifications: the list, mark read, clear, the per-kind switches, and a
 * test button. The notifiable is the user model (Notifiable, HasNotificationPreferences).
 */
class NotificationController
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('foundation::notifications.index', [
            'layout' => self::layout(),
            'user' => $user,
            'notifications' => $user->notifications()->paginate((int) config('foundation.notifications.per_page', 20)),
            'unread' => $user->unreadNotifications()->count(),
            'kinds' => method_exists($user, 'notificationKinds') ? $user->notificationKinds() : [],
            'canTest' => method_exists($user, 'pushSubscriptions') && filled(config('webpush.vapid.public_key')),
        ]);
    }

    /** Mark one read and go to the page it is about. */
    public function read(Request $request, string $id): RedirectResponse
    {
        $notification = $this->find($request, $id);
        $notification->markAsRead();

        return redirect()->to(self::safeUrl((string) ($notification->data['url'] ?? '')) ?? route('foundation.notifications'));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', __('All caught up.'));
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $this->find($request, $id)->delete();

        return back();
    }

    public function preferences(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(method_exists($user, 'setNotificationPreferences'), 404);

        $user->setNotificationPreferences(
            collect($user->notificationKinds())->mapWithKeys(fn (string $kind) => [$kind => $request->boolean('kinds.'.$kind)])->all(),
        );

        return back()->with('status', __('Notification settings saved.'));
    }

    public function test(Request $request): RedirectResponse
    {
        $request->user()->notify(new TestNotification);

        return back()->with('status', __('Test sent. It shows in the list below and, if this device has notifications on, on this device too.'));
    }

    public static function layout(): string
    {
        return McpOAuth::resolveLayout((string) (config('foundation.notifications.layout') ?? config('foundation.admin.layout') ?? config('foundation.mcp.app_layout', 'app-layout')));
    }

    /** A same-site path only: a notification's url is app-written but still never an open redirect. */
    public static function safeUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }

        if (Str::startsWith($url, '/') && ! Str::startsWith($url, ['//', '/'.chr(92)])) {
            return $url;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return $host !== null && $host === request()->getHost() ? $url : null;
    }

    private function find(Request $request, string $id): DatabaseNotification
    {
        return $request->user()->notifications()->whereKey($id)->firstOrFail();
    }
}
