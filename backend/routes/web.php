<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

// Public website (Sprint 4D): the locked v4 landing page, built from blocks.
Route::get('/', [SiteController::class, 'home'])->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/content.php';
require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
