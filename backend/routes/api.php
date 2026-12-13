<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ConsentController;
use Illuminate\Support\Facades\Route;

/*
| Versioned API used by the student app (Android, iOS, web), portals and the WhatsApp bot.
| All routes are prefixed with /api/v1.
*/

Route::get('/health', HealthController::class)->name('api.health');

// Sign-in by mobile OTP (WhatsApp first, SMS backup). Limits per IP on top of per-number limits.
Route::prefix('auth')->name('api.auth.')->middleware('throttle:20,1')->group(function () {
    Route::post('otp', [AuthController::class, 'requestOtp'])->name('otp');
    Route::post('otp/{challenge}/resend', [AuthController::class, 'resend'])->name('resend');
    Route::post('verify', [AuthController::class, 'verify'])->name('verify');
});

Route::middleware(['auth:sanctum', 'student'])->name('api.')->group(function () {
    Route::get('me', [AuthController::class, 'me'])->name('me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

    Route::get('consent/notice', [ConsentController::class, 'notice'])->name('consent.notice');
    Route::get('consent', [ConsentController::class, 'status'])->name('consent.status');
    Route::post('consent', [ConsentController::class, 'store'])->name('consent.store');
    Route::post('consent/parent', [ConsentController::class, 'requestParent'])->middleware('throttle:6,1')->name('consent.parent');
    Route::post('consent/withdraw', [ConsentController::class, 'withdraw'])->name('consent.withdraw');
});
