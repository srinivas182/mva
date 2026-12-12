<?php

use App\Http\Controllers\Api\HealthController;
use Illuminate\Support\Facades\Route;

/*
| Versioned API used by the student app (Android, iOS, web), portals and the WhatsApp bot.
| All routes are prefixed with /api/v1.
*/

Route::get('/health', HealthController::class)->name('api.health');
