<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PayController;
use App\Http\Controllers\PayPlansController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

// Public website (Sprint 4D): the locked v4 landing page, built from blocks.
Route::get('/', [SiteController::class, 'home'])->name('home');

// Sprint 7C: the hosted checkout page and invoice PDFs, both behind short-lived signed links.
Route::get('pay/{payment}', [PayController::class, 'show'])->whereNumber('payment')->middleware('signed')->name('pay.show');
// Sprint 9A: website-only payments. The signed link is sent by WhatsApp or SMS; the app never links here.
Route::get('pay/s/{student}', [PayPlansController::class, 'show'])->middleware('signed')->name('pay.plans');
Route::post('pay/s/{student}', [PayPlansController::class, 'start'])->middleware(['signed', 'throttle:10,1'])->name('pay.plans.start');
Route::get('pay/done', [PayPlansController::class, 'done'])->name('pay.done');
Route::get('invoices/{invoice}.pdf', [PayController::class, 'invoice'])->middleware('signed')->name('invoices.pdf');

Route::middleware(['auth', 'two-factor', 'audit'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/content.php';
require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Sprint 8B: pages made in the page builder (/about, /fees …). Registered as the fallback, so it never hides an app route.
Route::fallback([SiteController::class, 'fallback']);
