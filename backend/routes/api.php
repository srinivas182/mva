<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ConsentController;
use App\Http\Controllers\Api\V1\DoubtController;
use App\Http\Controllers\Api\V1\LessonController;
use App\Http\Controllers\Api\V1\OnboardingController;
use App\Http\Controllers\Api\V1\PlanController;
use Illuminate\Support\Facades\Route;

/*
| Versioned API used by the student app (Android, iOS, web), portals and the WhatsApp bot.
| All routes are prefixed with /api/v1.
*/

Route::get('/health', HealthController::class)->name('api.health');

// Sign-in by mobile OTP (WhatsApp first, SMS backup). Limits per IP on top of per-number limits.
Route::prefix('auth')->name('api.auth.')->middleware('throttle:auth')->group(function () {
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
    Route::post('consent/parent', [ConsentController::class, 'requestParent'])->middleware('throttle:parent-consent')->name('consent.parent');
    Route::post('consent/withdraw', [ConsentController::class, 'withdraw'])->name('consent.withdraw');
});

// Onboarding and the starting check: only after consent is complete.
Route::middleware(['auth:sanctum', 'student:consented'])->name('api.')->group(function () {
    Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
    Route::post('diagnostics', [OnboardingController::class, 'startDiagnostic'])->name('diagnostics.start');
    Route::get('diagnostics/{diagnostic}/next', [OnboardingController::class, 'next'])->name('diagnostics.next');
    Route::post('diagnostics/{diagnostic}/answers', [OnboardingController::class, 'answer'])->middleware('throttle:check-answer')->name('diagnostics.answer');
    Route::get('diagnostics/{diagnostic}/map', [OnboardingController::class, 'map'])->name('diagnostics.map');
});

// The daily plan: after onboarding.
Route::middleware(['auth:sanctum', 'student:consented'])->prefix('plan')->name('api.plan.')->group(function () {
    Route::get('today', [PlanController::class, 'today'])->name('today');
    Route::get('week', [PlanController::class, 'week'])->name('week');
    Route::get('chapters', [PlanController::class, 'chapters'])->name('chapters');
    Route::post('tasks/{task}/done', [PlanController::class, 'done'])->middleware('throttle:task-done')->name('done');
});

// Lessons (Sprint 4B): expert-approved only.
Route::middleware(['auth:sanctum', 'student:consented'])->name('api.lessons.')->group(function () {
    Route::get('units/{unit}/lessons', [LessonController::class, 'unit'])->name('unit');
    Route::get('lessons/{lesson}', [LessonController::class, 'show'])->name('show');
    Route::post('lessons/{lesson}/progress', [LessonController::class, 'progress'])->middleware('throttle:lesson-progress')->name('progress');
    Route::post('lessons/{lesson}/ask', [DoubtController::class, 'ask'])->middleware('throttle:ask-teacher')->name('ask');
    Route::get('doubts', [DoubtController::class, 'index'])->name('doubts');
    Route::post('doubts/{doubt}/feedback', [DoubtController::class, 'feedback'])->name('doubts.feedback');
});
// Model files load inside the 3D view, which cannot send the app's token: a signed link instead.
Route::get('models/{model}.glb', [LessonController::class, 'model'])->middleware('signed')->name('api.lessons.model');
