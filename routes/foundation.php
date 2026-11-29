<?php

use Illuminate\Support\Facades\Route;
use Sunlit\Foundation\Http\Controllers\LegalController;
use Sunlit\Foundation\Http\Controllers\PushSubscriptionController;
use Sunlit\Foundation\Http\Controllers\SmsController;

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

if (config('foundation.legal.routes')) {
    Route::middleware('web')->group(function () {
        Route::get((string) config('foundation.legal.privacy_path', 'privacy'), [LegalController::class, 'privacy'])->name('foundation.privacy');
        Route::get((string) config('foundation.legal.sms_terms_path', 'sms-terms'), [LegalController::class, 'smsTerms'])->name('foundation.sms-terms');
    });
}
