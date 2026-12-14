<?php

use App\Services\Billing\PlanReminders;
use App\Services\Billing\Referrals;
use App\Services\Costs\VideoCosts;
use App\Services\Learning\Tips;
use App\Services\Messaging\ParentBot;
use App\Services\Partners\Misuse;
use App\Services\Partners\Payouts;
use App\Services\Partners\Seats;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Yesterday's video data delivered, from Bunny and VdoCipher (VdoCipher publishes about 05:30 UTC).
Artisan::command('mva:sync-usage {--date= : Day to sync, default yesterday}', function (VideoCosts $costs) {
    $day = $this->option('date') ? Carbon::parse($this->option('date')) : now()->subDay();
    $done = $costs->syncDay($day);
    $this->info('Synced '.$day->toDateString().': '.($done ? implode(', ', $done) : 'no video provider connected'));
})->purpose('Store yesterday\'s video GB for the cost reports');

Schedule::command('mva:sync-usage')->dailyAt('06:30')->timezone('UTC')->withoutOverlapping();

// Morning and night tips from Gargi (Sprint 7A): built and sent at each student's chosen times.
Artisan::command('mva:send-tips', function (Tips $tips) {
    $this->info('Tips built: '.$tips->sendDue());
})->purpose('Build and send the morning and night tips that are due');

Schedule::command('mva:send-tips')->everyFiveMinutes()->withoutOverlapping();

// Sprint 7D: the Sunday parent summary on WhatsApp (sends once, at HQ's day and hour, IST).
Artisan::command('mva:parent-weekly', function (ParentBot $bot) {
    $this->info('Parent summaries sent: '.$bot->sendWeekly());
})->purpose('Send the Sunday parent summaries that are due');
Schedule::command('mva:parent-weekly')->hourly()->withoutOverlapping();

// Sprint 8A: referral rewards that have passed the refund window (free days, cashback or both).
Artisan::command('mva:referral-rewards', function (Referrals $referrals) {
    $this->info('Referrals settled: '.$referrals->settle());
})->purpose('Give referral rewards that are due');
Schedule::command('mva:referral-rewards')->hourly()->withoutOverlapping();

// Sprint 9A: plan reminders with a website pay link (the app never sells). Daily in the early evening, India time.
Artisan::command('mva:plan-reminders', function (PlanReminders $reminders) {
    $this->info('Students reminded: '.$reminders->send());
})->purpose('Remind students and parents before a plan ends, with a website pay link');
Schedule::command('mva:plan-reminders')->dailyAt('18:30')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 9C: unused seats lapse when their order's year is up.
Artisan::command('mva:expire-seats', function (Seats $seats) {
    $this->info('Seats expired: '.$seats->expire());
})->purpose('Mark unused seats past their expiry');
Schedule::command('mva:expire-seats')->dailyAt('01:10')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 9D: the month's partner payout run, made on the payout day (HQ reviews and approves it).
Artisan::command('mva:payout-run', function (Payouts $payouts) {
    $run = $payouts->createRun();
    $this->info($run ? "Payout run {$run->month}: {$run->items()->count()} partners." : 'Not the payout day yet.');
})->purpose('Create this month\'s partner payout run on the payout day');
Schedule::command('mva:payout-run')->dailyAt('07:10')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 9E: misuse checks on partners and their codes (alerts for HQ; automatic holds only for clear cases).
Artisan::command('mva:misuse-check', function (Misuse $misuse) {
    $this->info('New alerts: '.$misuse->check());
})->purpose('Check partners and codes for misuse');
Schedule::command('mva:misuse-check')->dailyAt('02:20')->timezone('Asia/Kolkata')->withoutOverlapping();
