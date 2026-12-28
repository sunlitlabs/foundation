<?php

use Illuminate\Support\Facades\Route;
use Sunlit\Foundation\Http\Controllers\AccessTokenController;
use Sunlit\Foundation\Http\Controllers\ConnectedAppsController;
use Sunlit\Foundation\Http\Controllers\LegalController;
use Sunlit\Foundation\Http\Controllers\NotificationController;
use Sunlit\Foundation\Http\Controllers\PushSubscriptionController;
use Sunlit\Foundation\Http\Controllers\SetupController;
use Sunlit\Foundation\Http\Controllers\SmsController;
use Sunlit\Foundation\Http\Controllers\SystemAdminController;
use Sunlit\Foundation\Http\Middleware\EnsureAbility;
use Sunlit\Foundation\Http\Middleware\EnsureAdmin;

// Same-origin script for the package's screens: a strict CSP blocks inline event handlers.
Route::get('foundation/{name}.js', \Sunlit\Foundation\Support\Script::class)
    ->whereIn('name', ['actions', 'updating'])
    ->name('foundation.script');

if (config('foundation.sms.routes')) {
    $path = trim((string) config('foundation.sms.path', 'sms'), '/');

    // Outside the web group: the provider posts here without a session or CSRF token.
    Route::post($path.'/inbound', [SmsController::class, 'inbound'])
        ->middleware('throttle:120,1')
        ->name('foundation.sms.inbound');

    Route::middleware('web')->group(function () use ($path) {
        Route::get($path.'/confirm/{token}', [SmsController::class, 'show'])->name('foundation.sms.confirm');
        Route::post($path.'/confirm/{token}', [SmsController::class, 'confirm'])
            ->middleware('throttle:20,1')
            ->name('foundation.sms.confirm.store');
    });
}

if (config('foundation.push.routes')) {
    Route::middleware(['web', 'auth'])->group(function () {
        $path = trim((string) config('foundation.push.path', 'push/subscriptions'), '/');

        Route::post($path, [PushSubscriptionController::class, 'store'])->name('push.subscribe');
        Route::delete($path, [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
    });
}

if (config('foundation.notifications.routes')) {
    Route::middleware(['web', 'auth'])->group(function () {
        $path = trim((string) config('foundation.notifications.path', 'notifications'), '/');

        Route::get($path, [NotificationController::class, 'index'])->name('foundation.notifications');
        Route::post($path.'/test', [NotificationController::class, 'test'])->middleware('throttle:6,1')->name('foundation.notifications.test');
        Route::patch($path.'/preferences', [NotificationController::class, 'preferences'])->name('foundation.notifications.preferences');
        Route::post($path.'/read-all', [NotificationController::class, 'readAll'])->name('foundation.notifications.read-all');
        Route::post($path.'/{id}/read', [NotificationController::class, 'read'])->name('foundation.notifications.read');
        Route::delete($path.'/{id}', [NotificationController::class, 'destroy'])->name('foundation.notifications.destroy');
    });
}

// Same-origin stylesheets for the package's own pages: a strict CSP blocks <style> elements.
Route::get('foundation/{name}.css', \Sunlit\Foundation\Support\Stylesheet::class)
    ->whereIn('name', ['page', 'admin', 'unsaved', 'updating'])
    ->name('foundation.stylesheet');

if (config('foundation.legal.routes')) {
    Route::middleware('web')->group(function () {
        Route::get((string) config('foundation.legal.privacy_path', 'privacy'), [LegalController::class, 'privacy'])->name('foundation.privacy');
        Route::get((string) config('foundation.legal.sms_terms_path', 'sms-terms'), [LegalController::class, 'smsTerms'])->name('foundation.sms-terms');
    });
}

if (\Sunlit\Foundation\Mcp\McpOAuth::available()) {
    Route::middleware(['web', 'auth'])->group(function () {
        $path = trim((string) config('foundation.mcp.connections_path', 'connected-apps'), '/');
        Route::get($path, [ConnectedAppsController::class, 'index'])->name('foundation.connected-apps');
        Route::delete($path.'/{client}', [ConnectedAppsController::class, 'destroy'])->name('foundation.connected-apps.destroy');

        Route::middleware(EnsureAbility::class.':mcp.manage')->group(function () {
            $admin = trim((string) config('foundation.mcp.admin_path', 'admin/connected-apps'), '/');
            Route::get($admin, [ConnectedAppsController::class, 'admin'])->name('foundation.connected-apps.admin');
            Route::delete($admin.'/{client}/users/{user}', [ConnectedAppsController::class, 'adminRevoke'])->name('foundation.connected-apps.admin.revoke');
            Route::delete($admin.'/{client}', [ConnectedAppsController::class, 'adminRevokeClient'])->name('foundation.connected-apps.admin.block');
        });
    });
}

if (config('foundation.mcp.tokens.routes') || \Sunlit\Foundation\Mcp\McpOAuth::adminPageEnabled()) {
    Route::middleware(['web', 'auth'])->group(function () {
        $path = trim((string) config('foundation.mcp.tokens.path', 'access-tokens'), '/');
        Route::post($path, [AccessTokenController::class, 'store'])->middleware('throttle:20,1')->name('foundation.access-tokens.store');
        Route::delete($path.'/{token}', [AccessTokenController::class, 'destroy'])->whereNumber('token')->name('foundation.access-tokens.destroy');
    });
}

if (config('foundation.invitations.enabled')) {
    Route::middleware('web')->group(function () {
        $path = trim((string) config('foundation.invitations.path', 'invite'), '/');
        $link = \Sunlit\Foundation\Http\Controllers\InvitationLinkController::class;

        Route::get($path.'/join/{code}', [$link, 'showCode'])->middleware('throttle:30,1')->name('foundation.invite.code');
        Route::post($path.'/join/{code}', [$link, 'answerCode'])->middleware('throttle:10,1')->name('foundation.invite.code.answer');
        Route::post($path.'/{token}/answer', [$link, 'answer'])->middleware('throttle:10,1')->name('foundation.invite.answer');
        Route::get($path.'/{token}', [$link, 'show'])->middleware('throttle:30,1')->name('foundation.invite');
        Route::post($path.'/{token}', [$link, 'store'])->middleware('throttle:10,1')->name('foundation.invite.claim');
    });

    Route::middleware(['web', 'auth'])->group(function () {
        $controller = \Sunlit\Foundation\Http\Controllers\InvitationsController::class;

        // A person's own invitations; the controller 404s anyone who may not invite.
        $mine = trim((string) config('foundation.invitations.mine_path', 'invitations'), '/');
        Route::get($mine, [$controller, 'index'])->name('foundation.invitations');
        Route::post($mine, [$controller, 'store'])->middleware('throttle:20,1')->name('foundation.invitations.store');
        Route::delete($mine.'/{invitation}', [$controller, 'destroy'])->whereNumber('invitation')->name('foundation.invitations.destroy');

        // What <x-foundation::invite-someone /> posts to, from any page.
        $someone = \Sunlit\Foundation\Http\Controllers\InviteSomeoneController::class;
        Route::post($mine.'/invite', [$someone, 'store'])->middleware('throttle:20,1')->name('foundation.invitations.invite');
        Route::post($mine.'/link', [$someone, 'code'])->middleware('throttle:20,1')->name('foundation.invitations.code');
        Route::post($mine.'/{invitation}/resend', [$someone, 'resend'])->middleware('throttle:10,1')->whereNumber('invitation')->name('foundation.invitations.resend');
        Route::post($mine.'/{invitation}/cancel', [$someone, 'cancel'])->middleware('throttle:30,1')->whereNumber('invitation')->name('foundation.invitations.cancel');

        if (config('foundation.admin.routes')) {
            $admin = trim((string) config('foundation.admin.path', 'admin/system'), '/').'/invitations';
            $ability = EnsureAbility::class.':people.manage';
            Route::get($admin, [$controller, 'index'])->middleware($ability)->name('foundation.admin.invitations');
            Route::post($admin, [$controller, 'store'])->middleware([$ability, 'throttle:30,1'])->name('foundation.admin.invitations.store');
            Route::delete($admin.'/{invitation}', [$controller, 'destroy'])->middleware($ability)->whereNumber('invitation')->name('foundation.admin.invitations.destroy');
        }
    });
}

if (config('foundation.setup.routes')) {
    Route::middleware('web')->group(function () {
        $path = trim((string) config('foundation.setup.path', 'setup'), '/');
        Route::get($path, [SetupController::class, 'show'])->name('foundation.setup');
        Route::post($path, [SetupController::class, 'store'])->middleware('throttle:10,1')->name('foundation.setup.store');
    });
}

if (config('foundation.admin.routes')) {
    Route::middleware(['web', 'auth'])->group(function () {
        $path = trim((string) config('foundation.admin.path', 'admin/system'), '/');
        $controller = SystemAdminController::class;
        $roles = \Sunlit\Foundation\Http\Controllers\AdminRolesController::class;
        $ability = fn (string $name) => EnsureAbility::class.':'.$name;

        Route::get($path, [$controller, 'index'])->middleware($ability('panel'))->name('foundation.admin');
        Route::get($path.'/checks', [$controller, 'checks'])->middleware([$ability('system.view'), 'throttle:20,1'])->name('foundation.admin.checks');

        Route::middleware($ability('people.view'))->group(function () use ($path, $controller) {
            Route::get($path.'/users', [$controller, 'users'])->name('foundation.admin.users');
        });
        Route::post($path.'/users/{user}/admin', [$controller, 'toggleAdmin'])->middleware([$ability('roles.assign'), 'throttle:30,1'])->name('foundation.admin.users.admin');
        Route::post($path.'/users/{user}/roles', [$controller, 'syncRoles'])->middleware([$ability('roles.assign'), 'throttle:30,1'])->name('foundation.admin.users.roles');
        Route::post($path.'/users', [$controller, 'store'])->middleware([$ability('people.manage'), 'throttle:30,1'])->name('foundation.admin.users.store');
        Route::delete($path.'/users/{user}', [$controller, 'destroy'])->middleware([$ability('people.manage'), 'throttle:30,1'])->name('foundation.admin.users.destroy');
        Route::post($path.'/users/{user}/approve', [$controller, 'approve'])->middleware([$ability('people.manage'), 'throttle:30,1'])->name('foundation.admin.users.approve');

        $failed = \Sunlit\Foundation\Http\Controllers\FailedJobsController::class;
        Route::middleware([$ability('queue.manage'), 'throttle:60,1'])->group(function () use ($path, $failed) {
            Route::post($path.'/failed-jobs/retry', [$failed, 'retryAll'])->name('foundation.admin.failed-jobs.retry-all');
            Route::post($path.'/failed-jobs/{job}/retry', [$failed, 'retry'])->name('foundation.admin.failed-jobs.retry');
            Route::delete($path.'/failed-jobs', [$failed, 'clear'])->name('foundation.admin.failed-jobs.clear');
            Route::delete($path.'/failed-jobs/{job}', [$failed, 'destroy'])->name('foundation.admin.failed-jobs.destroy');
        });

        if (config('foundation.admin.setup_page', true)) {
            Route::middleware($ability('setup.manage'))->group(function () use ($path) {
                Route::get($path.'/setup', [\Sunlit\Foundation\Http\Controllers\SystemSetupController::class, 'index'])->name('foundation.admin.setup');
                Route::post($path.'/setup/{group}', [\Sunlit\Foundation\Http\Controllers\SystemSetupController::class, 'save'])->middleware('throttle:20,1')->name('foundation.admin.setup.save');
                Route::delete($path.'/setup/{group}', [\Sunlit\Foundation\Http\Controllers\SystemSetupController::class, 'clear'])->middleware('throttle:20,1')->name('foundation.admin.setup.clear');
            });
        }

        if (\Sunlit\Foundation\Http\Controllers\SiteSettingsController::available()) {
            Route::middleware($ability('setup.manage'))->group(function () use ($path) {
                Route::get($path.'/site', [\Sunlit\Foundation\Http\Controllers\SiteSettingsController::class, 'show'])->name('foundation.admin.site');
                Route::post($path.'/site', [\Sunlit\Foundation\Http\Controllers\SiteSettingsController::class, 'save'])->middleware('throttle:20,1')->name('foundation.admin.site.save');
            });
        }

        Route::middleware([$ability('roles.manage'), 'throttle:30,1'])->group(function () use ($path, $roles) {
            Route::get($path.'/roles', [$roles, 'index'])->name('foundation.admin.roles');
            Route::post($path.'/roles', [$roles, 'store'])->name('foundation.admin.roles.store');
            Route::put($path.'/roles/{role}', [$roles, 'update'])->name('foundation.admin.roles.update');
            Route::delete($path.'/roles/{role}', [$roles, 'destroy'])->name('foundation.admin.roles.destroy');
            Route::post($path.'/roles/{role}/reset', [$roles, 'reset'])->name('foundation.admin.roles.reset');
        });
    });
}

if (config('foundation.admin.routes') && config('foundation.ai.enabled')) {
    Route::middleware(['web', 'auth', EnsureAbility::class.':ai.manage'])->group(function () {
        $path = trim((string) config('foundation.ai.path', 'admin/system/ai-providers'), '/');
        $controller = \Sunlit\Foundation\Http\Controllers\AiAdminController::class;

        Route::get($path, [$controller, 'show'])->name('foundation.admin.ai');
        Route::middleware('throttle:20,1')->group(function () use ($path, $controller) {
            Route::post($path, [$controller, 'save'])->name('foundation.admin.ai.save');
            Route::post($path.'/limits', [$controller, 'limits'])->name('foundation.admin.ai.limits');
            Route::post($path.'/test', [$controller, 'test'])->name('foundation.admin.ai.test');
            Route::delete($path.'/keys/{provider}', [$controller, 'forget'])->name('foundation.admin.ai.forget');
        });
    });
}

if (config('foundation.admin.routes') && config('foundation.sms.routes') && config('foundation.sms.admin_page', true)) {
    Route::middleware(['web', 'auth', EnsureAbility::class.':texting.manage'])->group(function () {
        $path = trim((string) config('foundation.sms.admin_path', 'admin/system/texting'), '/');

        Route::get($path, [\Sunlit\Foundation\Http\Controllers\SmsAdminController::class, 'index'])->name('foundation.admin.texting');
        Route::get($path.'/connection', [\Sunlit\Foundation\Http\Controllers\SmsAdminController::class, 'connection'])->middleware('throttle:20,1')->name('foundation.admin.texting.connection');
        Route::get($path.'/status', [\Sunlit\Foundation\Http\Controllers\SmsAdminController::class, 'status'])->middleware('throttle:60,1')->name('foundation.admin.texting.status');
        Route::post($path.'/ask', [\Sunlit\Foundation\Http\Controllers\SmsAdminController::class, 'ask'])->middleware('throttle:6,1')->name('foundation.admin.texting.ask');
        Route::post($path.'/send', [\Sunlit\Foundation\Http\Controllers\SmsAdminController::class, 'send'])->middleware('throttle:6,1')->name('foundation.admin.texting.send');
    });
}

if (\Sunlit\Foundation\Mcp\McpOAuth::adminPageEnabled()) {
    Route::middleware(['web', 'auth', EnsureAbility::class.':mcp.manage'])->group(function () {
        $path = trim((string) config('foundation.mcp.admin_page_path', 'admin/system/ai'), '/');
        Route::get($path, [\Sunlit\Foundation\Http\Controllers\McpAdminController::class, 'show'])->name('foundation.admin.mcp');
        Route::post($path, [\Sunlit\Foundation\Http\Controllers\McpAdminController::class, 'update'])->name('foundation.admin.mcp.update');
    });
}

if (config('foundation.feedback.enabled')) {
    Route::middleware(['web', 'auth'])->group(function () {
        $path = trim((string) config('foundation.feedback.path', 'feedback'), '/');
        $feedback = \Sunlit\Foundation\Http\Controllers\FeedbackController::class;

        Route::get($path, [$feedback, 'index'])->name('foundation.feedback.index');
        Route::get($path.'/new', [$feedback, 'create'])->name('foundation.feedback.create');
        Route::post($path, [$feedback, 'store'])->middleware('throttle:30,1')->name('foundation.feedback.store');
        Route::get($path.'/assets/html-to-image.js', [$feedback, 'script'])->name('foundation.feedback.script');
        Route::get($path.'/similar', [$feedback, 'similar'])->middleware('throttle:60,1')->name('foundation.feedback.similar');
        Route::get($path.'/attachments/{attachment}', [$feedback, 'attachment'])->name('foundation.feedback.attachment');
        Route::patch($path.'/messages/{message}', [$feedback, 'updateMessage'])->middleware('throttle:30,1')->name('foundation.feedback.messages.update');
        Route::delete($path.'/messages/{message}', [$feedback, 'destroyMessage'])->middleware('throttle:30,1')->name('foundation.feedback.messages.destroy');

        if (config('foundation.feedback.ideas.enabled', true)) {
            Route::get($path.'/ideas', [\Sunlit\Foundation\Http\Controllers\IdeasController::class, 'index'])->name('foundation.feedback.ideas');
        }

        Route::get($path.'/{number}', [$feedback, 'show'])->whereNumber('number')->name('foundation.feedback.show');
        Route::patch($path.'/{number}', [$feedback, 'update'])->whereNumber('number')->middleware('throttle:30,1')->name('foundation.feedback.update');
        Route::delete($path.'/{number}', [$feedback, 'destroy'])->whereNumber('number')->middleware('throttle:30,1')->name('foundation.feedback.destroy');
        Route::post($path.'/{number}/reply', [$feedback, 'reply'])->whereNumber('number')->middleware('throttle:30,1')->name('foundation.feedback.reply');
        Route::post($path.'/{number}/close', [$feedback, 'close'])->whereNumber('number')->middleware('throttle:30,1')->name('foundation.feedback.close');
        Route::post($path.'/{number}/reopen', [$feedback, 'reopen'])->whereNumber('number')->middleware('throttle:30,1')->name('foundation.feedback.reopen');
        Route::post($path.'/{number}/rate', [$feedback, 'rate'])->whereNumber('number')->middleware('throttle:30,1')->name('foundation.feedback.rate');
        Route::post($path.'/{number}/vote', [$feedback, 'vote'])->whereNumber('number')->middleware('throttle:60,1')->name('foundation.feedback.vote');
        Route::post($path.'/{number}/watch', [$feedback, 'watch'])->whereNumber('number')->middleware('throttle:60,1')->name('foundation.feedback.watch');
    });
}

if (config('foundation.feedback.enabled') && config('foundation.admin.routes')) {
    Route::middleware(['web', 'auth'])->group(function () {
        $path = trim((string) config('foundation.feedback.admin_path', 'admin/feedback'), '/');
        $admin = \Sunlit\Foundation\Http\Controllers\AdminFeedbackController::class;
        $accounts = \Sunlit\Foundation\Http\Controllers\AdminAccountsController::class;
        $canned = \Sunlit\Foundation\Http\Controllers\AdminCannedRepliesController::class;
        $can = fn (string $ability) => EnsureAbility::class.':'.$ability;

        Route::get($path, [$admin, 'index'])->middleware($can('tickets.view'))->name('foundation.admin.feedback');
        Route::get($path.'/export', [$admin, 'export'])->middleware($can('tickets.manage'))->name('foundation.admin.feedback.export');
        Route::post($path.'/bulk', [$admin, 'bulk'])->middleware([$can('tickets.reply'), 'throttle:30,1'])->name('foundation.admin.feedback.bulk');

        Route::middleware($can('tickets.manage'))->group(function () use ($path, $canned) {
            Route::get($path.'/canned', [$canned, 'index'])->name('foundation.admin.feedback.canned');
            Route::post($path.'/canned', [$canned, 'store'])->name('foundation.admin.feedback.canned.store');
            Route::put($path.'/canned/{reply}', [$canned, 'update'])->name('foundation.admin.feedback.canned.update');
            Route::delete($path.'/canned/{reply}', [$canned, 'destroy'])->name('foundation.admin.feedback.canned.destroy');
        });

        Route::middleware($can('accounts.view'))->group(function () use ($path, $accounts) {
            Route::get($path.'/people/{user}', [$accounts, 'person'])->name('foundation.admin.feedback.people');
            Route::get($path.'/accounts/{key}/{id}', [$accounts, 'account'])->name('foundation.admin.feedback.accounts');
        });
        Route::middleware([$can('accounts.notes'), 'throttle:30,1'])->group(function () use ($path, $accounts) {
            Route::post($path.'/people/{user}/notes', [$accounts, 'storePersonNote'])->name('foundation.admin.feedback.people.notes');
            Route::post($path.'/accounts/{key}/{id}/notes', [$accounts, 'storeAccountNote'])->name('foundation.admin.feedback.accounts.notes');
            Route::patch($path.'/notes/{note}', [$accounts, 'updateNote'])->name('foundation.admin.feedback.notes.update');
            Route::delete($path.'/notes/{note}', [$accounts, 'destroyNote'])->name('foundation.admin.feedback.notes.destroy');
        });

        Route::get($path.'/{number}', [$admin, 'show'])->whereNumber('number')->middleware($can('tickets.view'))->name('foundation.admin.feedback.show');
        Route::middleware([$can('tickets.reply'), 'throttle:60,1'])->group(function () use ($path, $admin) {
            Route::post($path.'/{number}/reply', [$admin, 'reply'])->whereNumber('number')->name('foundation.admin.feedback.reply');
            Route::post($path.'/{number}/status', [$admin, 'status'])->whereNumber('number')->name('foundation.admin.feedback.status');
            Route::post($path.'/{number}/assign', [$admin, 'assign'])->whereNumber('number')->name('foundation.admin.feedback.assign');
        });
        Route::middleware([$can('tickets.manage'), 'throttle:60,1'])->group(function () use ($path, $admin) {
            Route::patch($path.'/{number}', [$admin, 'update'])->whereNumber('number')->name('foundation.admin.feedback.update');
            Route::post($path.'/{number}/merge', [$admin, 'merge'])->whereNumber('number')->name('foundation.admin.feedback.merge');
            Route::delete($path.'/{number}', [$admin, 'destroy'])->whereNumber('number')->name('foundation.admin.feedback.destroy');
            Route::post($path.'/{number}/restore', [$admin, 'restore'])->whereNumber('number')->name('foundation.admin.feedback.restore');
        });
    });
}

Route::middleware(['web', 'auth'])->put(trim((string) config('foundation.timezone.path', 'timezone'), '/'), [\Sunlit\Foundation\Http\Controllers\TimezoneController::class, 'update'])
    ->name('foundation.timezone.update');
