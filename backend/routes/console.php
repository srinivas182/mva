<?php

use App\Models\Backup;
use App\Models\Pilot;
use App\Models\StudentProfile;
use App\Services\Admission\Certificates;
use App\Services\Admission\Guides;
use App\Services\Admission\Scholarships;
use App\Services\Admission\TalentSearches;
use App\Services\Billing\PlanReminders;
use App\Services\Billing\Referrals;
use App\Services\College\Effort;
use App\Services\College\QuestionOfTheDay;
use App\Services\Content\DuplicateDetector;
use App\Services\Content\ItemAnalytics;
use App\Services\Content\QuestionIndex;
use App\Services\Content\QuestionSupply;
use App\Services\Contributions\AnswerSignals;
use App\Services\Costs\VideoCosts;
use App\Services\Exams\ExamDays;
use App\Services\Identity\Retention;
use App\Services\Learning\Tips;
use App\Services\Messaging\ParentBot;
use App\Services\Messaging\StudentWhatsapp;
use App\Services\Ops\BackupCrypto;
use App\Services\Ops\Backups;
use App\Services\Ops\Health;
use App\Services\Outcomes\EarlyWarning;
use App\Services\Partners\Misuse;
use App\Services\Partners\Payouts;
use App\Services\Partners\Seats;
use App\Services\Pilots\DemoPilot;
use App\Services\Pilots\Pilots;
use App\Services\Wellbeing\Saathi;
use App\Services\Wellbeing\Sessions;
use App\Services\Wellbeing\Wellbeing;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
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

// Sprint 12A: a warm word from Gargi when a day or week went down (once each), sent in the evening.
Artisan::command('mva:encourage', function (Wellbeing $wellbeing) {
    $n = 0;
    StudentProfile::query()->whereNotNull('onboarded_at')->with('student')->chunkById(500, function ($profiles) use ($wellbeing, &$n) {
        foreach ($profiles as $p) {
            if ($p->student && $p->student->status !== 'blocked' && $wellbeing->evaluate($p->student)) {
                $n++;
            }
        }
    });
    $this->info("Encouragements: {$n}");
})->purpose('Send encouragement when a day or week went down');
Schedule::command('mva:encourage')->dailyAt('17:40')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 12B: Saathi conversations are deleted after 30 days; flagged words after 90 days.
Artisan::command('mva:saathi-prune', function () {
    $this->info('Deleted: '.Saathi::prune());
})->purpose('Delete old Saathi messages');
Schedule::command('mva:saathi-prune')->dailyAt('03:15')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 12D: a reminder about an hour before each counselling session.
Artisan::command('mva:session-reminders', function (Sessions $sessions) {
    $this->info('Reminders: '.$sessions->remind());
})->purpose('Remind students of counselling sessions');
Schedule::command('mva:session-reminders')->everyFiveMinutes()->withoutOverlapping();

// Sprint 13D: what students' answers say about each live question, for contributors and HQ.
Artisan::command('mva:question-signals', function (AnswerSignals $signals) {
    $this->info('Questions with signals: '.$signals->refresh());
})->purpose('Refresh answer signals on live questions');
Schedule::command('mva:question-signals')->dailyAt('02:40')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 14C: keep the next three months of Mayura Exam Day scheduled.
Artisan::command('mva:exam-days', function (ExamDays $days) {
    $this->info('Exam Days added: '.$days->schedule());
})->purpose('Schedule Mayura Exam Day for the next three months');
Schedule::command('mva:exam-days')->dailyAt('03:30')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 15A: a heartbeat so HQ → System health can tell the scheduler is running.
Artisan::command('mva:heartbeat', function () {
    Cache::put(Health::HEARTBEAT, now(), now()->addDay());
})->purpose('Record that the scheduler is running');
Schedule::command('mva:heartbeat')->everyMinute();

// Sprint 15A: a database backup every night, the restore drill every Sunday, old backups pruned.
Artisan::command('mva:backup', function (Backups $backups) {
    $b = $backups->run();
    $this->info("Backup {$b->status}: {$b->path}".($b->note ? " ({$b->note})" : ''));
    $this->info('Pruned: '.$backups->prune());

    return $b->status === 'ok' ? 0 : 1;
})->purpose('Back up the database');
Schedule::command('mva:backup')->dailyAt('02:10')->timezone('Asia/Kolkata')->withoutOverlapping();

Artisan::command('mva:backup-verify', function (Backups $backups) {
    $b = Backup::query()->where('status', 'ok')->latest('id')->first();
    if (! $b) {
        $this->error('No backup to check.');

        return 1;
    }
    $b = $backups->verify($b);
    $this->info(($b->verify_ok ? 'Passed: ' : 'Failed: ').$b->verify_note);

    return $b->verify_ok ? 0 : 1;
})->purpose('Restore drill: read back the latest backup');
Schedule::command('mva:backup-verify')->weeklyOn(0, '04:20')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 26D: the backup key, and opening an encrypted backup for a restore.
Artisan::command('mva:backup-key', function () {
    $this->line(BackupCrypto::newKey());
    $this->info('Put this in BACKUP_KEY and in the password manager. Without it, encrypted backups cannot be opened.');
})->purpose('Make a new backup encryption key');

Artisan::command('mva:backup-decrypt {encrypted} {output}', function (string $encrypted, string $output) {
    $key = BackupCrypto::key() ?? throw new RuntimeException('Set BACKUP_KEY first.');
    BackupCrypto::decryptFile($encrypted, $output, $key);
    $this->info("Decrypted to {$output}. Restore it as in docs/setup/backup-and-restore.md.");
})->purpose('Decrypt an MVA backup file for a restore');

// Sprint 15B: early warning for mentors and lecturers (before the evening study hours), with one short email each.
Artisan::command('mva:early-warning', function (EarlyWarning $warnings) {
    $this->info('New alerts: '.$warnings->run());
    $this->info('Emails: '.$warnings->notify());
})->purpose('Find students who have gone quiet or slowed down, and tell their mentor or lecturers');
Schedule::command('mva:early-warning')->dailyAt('16:40')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 15C: students who join a pilot's batches during the starting-check window join the pilot.
Artisan::command('mva:pilots', function (Pilots $pilots) {
    $n = Pilot::query()->where('status', 'running')->get()->sum(fn ($p) => $pilots->syncStudents($p));
    $this->info("Students added to pilots: {$n}");
})->purpose('Add new students to running pilots');
Schedule::command('mva:pilots')->dailyAt('05:20')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 15D: the demo pilot used to rehearse the pilot report and Gate 3 (sample data, clearly marked).
Artisan::command('mva:demo-pilot {--remove}', function (DemoPilot $demo) {
    if ($this->option('remove')) {
        $this->info('Removed demo students: '.$demo->remove());

        return;
    }
    $p = $demo->create();
    $this->info("Demo pilot #{$p->id} created: /hq/pilots/{$p->id}/report");
})->purpose('Create (or remove) the demo pilot with sample data');

// Sprint 16B: duplicate checks at scale.
Artisan::command('mva:question-index {--scan : also look for copies already in the bank}', function (QuestionIndex $index, DuplicateDetector $dupes) {
    $done = $index->rebuild();
    $this->info("Indexed {$done['questions']} questions and {$done['past']} past questions.");
    if ($this->option('scan')) {
        $r = $dupes->scan();
        $this->info("Checked {$r['checked']}: {$r['held']} held for HQ, {$r['reported']} expert-approved pairs to look at.");
    }
})->purpose('Build duplicate-check buckets and question families (run once after deploy, safe to repeat)');

// Sprint 16C: refill thin chapter × level × question-type cells (templates first, then AI within budget).
Artisan::command('mva:question-supply', function (QuestionSupply $supply) {
    $r = $supply->refill();
    $this->info("Thin cells: {$r->thin_cells} of {$r->cells}. Template variants: {$r->from_templates}. AI questions requested: {$r->ai_requested} (about ₹{$r->estimate_inr}).");
})->purpose('Nightly question refill for thin cells');
Schedule::command('mva:question-supply')->dailyAt('03:10')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 17A: how questions and lessons really work for students (before the 3:10 refill).
Artisan::command('mva:item-stats', function (ItemAnalytics $analytics) {
    $r = $analytics->run();
    $l = $analytics->lessons();
    $this->info("Questions analysed: {$r['questions']} ({$r['relevelled']} re-levelled, {$r['held']} held, {$r['review']} for HQ). Lessons scored: {$l}.");
})->purpose('Nightly item analytics and lesson quality');
Schedule::command('mva:item-stats')->dailyAt('02:40')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 22A: certificates ready early — monthly from Class 12 term 1, weekly before results.
Artisan::command('mva:certificate-reminders', function (Certificates $certificates) {
    $this->info('Certificate reminders sent: '.$certificates->remind());
})->purpose('Remind Class 12 students and their parents about certificates for college admission');
Schedule::command('mva:certificate-reminders')->dailyAt('18:10')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 22B: the counselling calendar — the day before a step opens and on its last day.
Artisan::command('mva:admission-reminders', function (Guides $guides) {
    $this->info('Counselling reminders sent: '.$guides->remind());
})->purpose('Remind students the day before a counselling step opens and on its last day');
Schedule::command('mva:admission-reminders')->dailyAt('07:40')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 22D: scholarship deadlines — 14 and 3 days before, to students they may fit and their parents.
Artisan::command('mva:scholarship-reminders', function (Scholarships $scholarships) {
    $this->info('Scholarship reminders sent: '.$scholarships->remind());
})->purpose('Remind students (and parents) of scholarship deadlines that may fit them');
Schedule::command('mva:scholarship-reminders')->dailyAt('18:20')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 22E: open talent searches when their time comes, close and flag them when they end.
Artisan::command('mva:talent', function (TalentSearches $talent) {
    $r = $talent->tick();
    $this->info("Talent searches opened: {$r['opened']}, closed: {$r['closed']}");
})->purpose('Open and close MVA talent searches on time');
Schedule::command('mva:talent')->everyFifteenMinutes()->withoutOverlapping();

// Sprint 23A: question of the day (send and reveal on time) and the WhatsApp practice route.
Artisan::command('mva:qotd', function (QuestionOfTheDay $qotd, StudentWhatsapp $whatsapp) {
    $r = $qotd->tick();
    $this->info("Questions of the day sent to {$r['sent']} students; answers to {$r['revealed']}. WhatsApp practice started: ".$whatsapp->daily());
    $this->info('College session reminders: '.app(App\Services\College\Sessions::class)->remind()); // Sprint 23B
})->purpose('Send questions of the day, reveal their answers, and start the daily WhatsApp practice');
Schedule::command('mva:qotd')->everyFiveMinutes()->withoutOverlapping();

// Sprint 23C: badges for effort and mastery, awarded each evening.
Artisan::command('mva:badges', function (Effort $effort) {
    $this->info('Badges awarded: '.$effort->awardAll());
})->purpose('Award effort and mastery badges to recently active students');
Schedule::command('mva:badges')->dailyAt('20:40')->timezone('Asia/Kolkata')->withoutOverlapping();

// Sprint 25C (DPDP): unused accounts (3 years, 48-hour notice), old sign-in codes, security log after 2 years.
Artisan::command('mva:retention', function (Retention $retention) {
    $this->info(json_encode($retention->run()));
})->purpose('Delete what is no longer needed (DPDP retention)');
Schedule::command('mva:retention')->dailyAt('03:40')->timezone('Asia/Kolkata')->withoutOverlapping();
