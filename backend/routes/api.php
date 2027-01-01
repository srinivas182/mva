<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\V1\AdmissionController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\ClientReportController;
use App\Http\Controllers\Api\V1\CollegeController;
use App\Http\Controllers\Api\V1\CommunityController;
use App\Http\Controllers\Api\V1\ConsentController;
use App\Http\Controllers\Api\V1\DoubtController;
use App\Http\Controllers\Api\V1\ExamChecklistController;
use App\Http\Controllers\Api\V1\ExamDayController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\LanguageController;
use App\Http\Controllers\Api\V1\LessonController;
use App\Http\Controllers\Api\V1\OnboardingController;
use App\Http\Controllers\Api\V1\PackController;
use App\Http\Controllers\Api\V1\PaperTestController;
use App\Http\Controllers\Api\V1\ParentShareController;
use App\Http\Controllers\Api\V1\PartnerShareController;
use App\Http\Controllers\Api\V1\PilotController;
use App\Http\Controllers\Api\V1\PlanController;
use App\Http\Controllers\Api\V1\PracticeController;
use App\Http\Controllers\Api\V1\RehearsalController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SkillsController;
use App\Http\Controllers\Api\V1\SolveVideoController;
use App\Http\Controllers\Api\V1\TestController;
use App\Http\Controllers\Api\V1\TipController;
use App\Http\Controllers\Api\V1\WellbeingController;
use App\Http\Controllers\PayController;
use App\Http\Controllers\WhatsappWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Versioned API used by the student app (Android, iOS, web), portals and the WhatsApp bot.
| All routes are prefixed with /api/v1.
*/

Route::get('/health', HealthController::class)->name('api.health');

// Sprint 24D: languages students can choose, and the app words for each (also before sign-in).
Route::get('languages', [LanguageController::class, 'index'])->middleware('throttle:60,1')->name('api.languages');
Route::get('languages/{code}', [LanguageController::class, 'strings'])->middleware('throttle:60,1')->where('code', '[a-z]{2,3}')->name('api.languages.strings');

// Sign-in by mobile OTP (WhatsApp first, SMS backup). Limits per IP on top of per-number limits.
Route::prefix('auth')->name('api.auth.')->middleware('throttle:auth')->group(function () {
    Route::get('security-config', [AuthController::class, 'securityConfig'])->name('security_config'); // Sprint 26A
    Route::post('otp', [AuthController::class, 'requestOtp'])->name('otp');
    Route::post('otp/{challenge}/resend', [AuthController::class, 'resend'])->name('resend');
    Route::post('verify', [AuthController::class, 'verify'])->name('verify');
    // Sprint 23F: shared tablets (switch with a PIN) and college lab computers.
    Route::post('shared/members', [AuthController::class, 'sharedMembers'])->name('shared.members');
    Route::post('shared/switch', [AuthController::class, 'sharedSwitch'])->middleware('throttle:10,1')->name('shared.switch');
    Route::post('lab/check', [AuthController::class, 'labCheck'])->middleware('throttle:10,1')->name('lab.check');
    Route::post('lab/sign-in', [AuthController::class, 'labSignIn'])->middleware('throttle:10,1')->name('lab.sign_in');
});

Route::middleware(['auth:sanctum', 'student'])->name('api.')->group(function () {
    Route::get('me', [AuthController::class, 'me'])->name('me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->middleware('throttle:auth')->name('auth.logout');
    Route::post('auth/shared/leave', [AuthController::class, 'sharedLeave'])->middleware('throttle:auth')->name('auth.shared.leave');
    Route::get('lab', [AuthController::class, 'labState'])->name('lab.state');
    Route::put('me/language', [AuthController::class, 'language'])->middleware('throttle:10,1')->name('me.language');
    Route::put('lab/pin', [AuthController::class, 'labPin'])->middleware('throttle:10,1')->name('lab.pin');

    Route::get('consent/notice', [ConsentController::class, 'notice'])->name('consent.notice');
    Route::get('consent', [ConsentController::class, 'status'])->name('consent.status');
    Route::post('consent', [ConsentController::class, 'store'])->middleware('throttle:parent-consent')->name('consent.store');
    Route::post('consent/parent', [ConsentController::class, 'requestParent'])->middleware('throttle:parent-consent')->name('consent.parent');
    Route::post('consent/withdraw', [ConsentController::class, 'withdraw'])->middleware('throttle:parent-consent')->name('consent.withdraw');
    Route::get('account/data', [ConsentController::class, 'data'])->middleware('throttle:10,1')->name('account.data'); // Sprint 25C
    Route::post('account/delete', [ConsentController::class, 'destroy'])->middleware('throttle:parent-consent')->name('account.delete');
});

// Onboarding and the starting check: only after consent is complete.
Route::middleware(['auth:sanctum', 'student:consented'])->name('api.')->group(function () {
    Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('onboarding', [OnboardingController::class, 'store'])->middleware('throttle:task-done')->name('onboarding.store');
    Route::post('diagnostics', [OnboardingController::class, 'startDiagnostic'])->middleware('throttle:test-start')->name('diagnostics.start');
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
Route::middleware(['auth:sanctum', 'student:consented', 'access'])->name('api.lessons.')->group(function () {
    Route::get('units/{unit}/lessons', [LessonController::class, 'unit'])->name('unit');
    Route::get('lessons/{lesson}', [LessonController::class, 'show'])->name('show');
    Route::post('lessons/{lesson}/progress', [LessonController::class, 'progress'])->middleware('throttle:lesson-progress')->name('progress');
    Route::post('lessons/{lesson}/ask', [DoubtController::class, 'ask'])->middleware('throttle:ask-teacher')->name('ask');
    Route::get('doubts', [DoubtController::class, 'index'])->name('doubts');
    Route::post('ask', [DoubtController::class, 'mayura'])->middleware('throttle:ask-teacher')->name('mayura');
    Route::get('ask/teachers', [DoubtController::class, 'teachers'])->name('mayura.teachers');
    Route::get('doubts/{doubt}/photo', [DoubtController::class, 'photo'])->name('doubts.photo');
    Route::post('doubts/{doubt}/feedback', [DoubtController::class, 'feedback'])->name('doubts.feedback');
});
// Practice (Sprint 5): the ladder, mistake notebook, flashcards and examiner card.
Route::middleware(['auth:sanctum', 'student:consented', 'access'])->name('api.practice.')->group(function () {
    Route::get('practice', [PracticeController::class, 'overview'])->name('overview');
    Route::post('practice/sessions', [PracticeController::class, 'start'])->middleware('throttle:test-start')->name('start');
    Route::get('practice/sessions/{session}', [PracticeController::class, 'show'])->name('show');
    Route::post('practice/sessions/{session}/hint', [PracticeController::class, 'hint'])->middleware('throttle:practice-hint')->name('hint');
    Route::post('practice/sessions/{session}/answers', [PracticeController::class, 'answer'])->middleware('throttle:practice-answer')->name('answer');
    Route::post('practice/sessions/{session}/stop', [PracticeController::class, 'stop'])->name('stop');
    Route::get('practice/drills', [PracticeController::class, 'drills'])->middleware('throttle:practice-pack')->name('drills');
    Route::post('practice/attempts/{attempt}/explain', [PracticeController::class, 'explain'])->middleware('throttle:explain-back')->name('explain');
    Route::post('practice/attempts/{attempt}/cause', [PracticeController::class, 'cause'])->middleware('throttle:practice-answer')->name('cause');
    Route::get('units/{unit}/practice-pack', [PracticeController::class, 'pack'])->middleware('throttle:practice-pack')->name('pack');
    Route::post('units/{unit}/practice-pack/changes', [PracticeController::class, 'packChanges'])->middleware('throttle:practice-pack')->name('pack.changes');
    Route::post('practice/sync', [PracticeController::class, 'sync'])->middleware('throttle:practice-pack')->name('sync');
    Route::get('mistakes', [PracticeController::class, 'notebook'])->name('mistakes');
    Route::get('units/{unit}/examiner', [PracticeController::class, 'examiner'])->name('examiner');
    Route::get('flashcards', [PracticeController::class, 'flashcards'])->name('flashcards');
    Route::post('flashcards/review', [PracticeController::class, 'review'])->middleware('throttle:practice-answer')->name('flashcards.review');
});
// "Report a problem" (Sprint 5E): from students and experts using the app.
Route::middleware(['auth:sanctum', 'student:consented'])->name('api.reports.')->group(function () {
    Route::post('reports', [ReportController::class, 'store'])->middleware('throttle:report')->name('store');
    Route::post('checks', [ReportController::class, 'looksRight'])->middleware('throttle:60,1')->name('checks'); // Sprint 17A
    Route::get('reports', [ReportController::class, 'index'])->name('index');
});
// Tests and mocks (Sprint 6).
// Sprint 17B: skill score, readiness and dream-college goal.
// Sprint 19A: topic packs.
Route::middleware(['auth:sanctum', 'student:consented', 'access'])->name('api.packs.')->group(function () {
    Route::get('units/{unit}/topics', [PackController::class, 'unit'])->name('unit');
    Route::get('units/{unit}/pack', [PackController::class, 'chapter'])->name('chapter');
    Route::get('units/{unit}/revision', [PackController::class, 'revision'])->name('revision');
    Route::get('glossary', [PackController::class, 'glossary'])->name('glossary');
    Route::get('glossary/terms', [PackController::class, 'terms'])->name('glossary.terms'); // Sprint 24B
    Route::get('topics/{topic}/pack', [PackController::class, 'show'])->name('show');
    Route::post('topics/{topic}/pack/done', [PackController::class, 'done'])->middleware('throttle:task-done')->name('done');
});
Route::get('units/{unit}/revision/{student}.pdf', [PackController::class, 'revisionPdf'])->middleware(['signed', 'throttle:20,1'])->name('units.revision.pdf');
Route::get('units/{unit}/cheatsheet/{student}.pdf', [PackController::class, 'cheatSheetPdf'])->middleware(['signed', 'throttle:20,1'])->name('units.cheatsheet.pdf');
Route::get('rehearsals/checklist/{student}.pdf', [RehearsalController::class, 'checklist'])->middleware(['signed', 'throttle:20,1'])->name('rehearsals.checklist');
Route::get('topics/{topic}/study/{student}', [PackController::class, 'study'])->middleware(['signed', 'throttle:30,1'])->name('topics.study'); // Sprint 28D
Route::get('units/{unit}/booklet/{student}', [PackController::class, 'booklet'])->middleware(['signed', 'throttle:20,1'])->name('units.booklet');
Route::get('topics/{topic}/notes/{student}.pdf', [PackController::class, 'notesPdf'])->middleware(['signed', 'throttle:20,1'])->name('topics.notes.pdf');

// Sprint 18D: the improvement promise works even when access has run out (that is when it matters).
Route::middleware(['auth:sanctum', 'student:consented'])->name('api.promise.')->group(function () {
    Route::get('promise', [SkillsController::class, 'promise'])->name('show');
    Route::post('promise/claim', [SkillsController::class, 'claimPromise'])->middleware('throttle:redeem')->name('claim');
});

Route::middleware(['auth:sanctum', 'student:consented', 'access'])->name('api.skills.')->group(function () {
    Route::get('skills', [SkillsController::class, 'index'])->name('index');
    Route::post('skills/goal', [SkillsController::class, 'goal'])->name('goal');
    Route::post('skills/last-score', [SkillsController::class, 'lastScore'])->name('last-score');
    Route::get('habit', [SkillsController::class, 'habit'])->name('habit'); // Sprint 17D
    Route::post('habit/goal', [SkillsController::class, 'dailyGoal'])->name('habit.goal');
});
Route::middleware(['auth:sanctum', 'student:consented', 'access'])->name('api.tests.')->group(function () {
    Route::get('tests', [TestController::class, 'index'])->name('index');
    Route::post('tests', [TestController::class, 'start'])->middleware('throttle:test-start')->name('start');
    Route::get('tests/{test}', [TestController::class, 'show'])->name('show');
    Route::put('tests/{test}/responses', [TestController::class, 'save'])->middleware('throttle:test-save')->name('save');
    Route::post('tests/{test}/submit', [TestController::class, 'submit'])->middleware('throttle:test-start')->name('submit');
    Route::get('tests/{test}/review', [TestController::class, 'review'])->name('review');
    // Sprint 14C: Mayura Exam Day.
    Route::get('exam-days', [ExamDayController::class, 'index'])->name('exam_days');
    Route::post('exam-days/{day}/start', [ExamDayController::class, 'start'])->middleware('throttle:test-start')->name('exam_days.start');
    // Sprint 15C: the student's pilot checks and feedback.
    Route::get('pilot', [PilotController::class, 'show'])->name('pilot');
    Route::post('pilot/check', [PilotController::class, 'check'])->middleware('throttle:test-start')->name('pilot.check');
    Route::post('pilot/feedback', [PilotController::class, 'feedback'])->middleware('throttle:redeem')->name('pilot.feedback');
    // Sprint 20C: solve-with-me videos for real past questions and for a submitted test's questions.
    Route::get('units/{unit}/past-questions', [SolveVideoController::class, 'pastForUnit'])->name('past_questions');
    Route::get('past-questions/{pastQuestion}/scene', [SolveVideoController::class, 'pastScene'])->name('past_questions.scene');
    Route::get('tests/{test}/questions/{question}/scene', [SolveVideoController::class, 'testScene'])->name('tests.question_scene');
    // Sprint 20B: five exam-day rehearsals, their debriefs and the first-10-minutes plan.
    Route::get('rehearsals', [RehearsalController::class, 'index'])->name('rehearsals');
    Route::post('rehearsals/{rehearsal}/start', [RehearsalController::class, 'start'])->middleware('throttle:test-start')->name('rehearsals.start');
    Route::post('rehearsals/{rehearsal}/debrief', [RehearsalController::class, 'debrief'])->middleware('throttle:test-save')->name('rehearsals.debrief');
    Route::put('rehearsals/plan', [RehearsalController::class, 'savePlan'])->middleware('throttle:test-save')->name('rehearsals.plan');
    // Sprint 14D: countdown to the real exam and the exam-day checklist.
    Route::get('exam-checklist', [ExamChecklistController::class, 'show'])->name('exam_checklist');
    Route::post('exam-checklist/tick', [ExamChecklistController::class, 'tick'])->middleware('throttle:test-save')->name('exam_checklist.tick');
    // Sprint 14B: paper tests with an MVA answer sheet read from a photo.
    Route::post('paper-tests', [PaperTestController::class, 'start'])->middleware('throttle:test-start')->name('paper.start');
    Route::get('paper-tests/{test}', [PaperTestController::class, 'show'])->name('paper.show');
    Route::post('paper-tests/{test}/scan', [PaperTestController::class, 'scan'])->middleware('throttle:test-start')->name('paper.scan');
    Route::post('paper-tests/{test}/confirm', [PaperTestController::class, 'confirm'])->middleware('throttle:test-start')->name('paper.confirm');
});
// Tips from Gargi and app notifications (Sprint 7A).
Route::middleware(['auth:sanctum', 'student:consented'])->name('api.tips.')->group(function () {
    Route::get('tips', [TipController::class, 'index'])->name('index');
    Route::get('tips/latest', [TipController::class, 'latest'])->name('latest');
    Route::post('tips/{tip}/read', [TipController::class, 'read'])->name('read');
    Route::post('push-token', [TipController::class, 'token'])->middleware('throttle:report')->name('token');
    Route::post('push-token/forget', [TipController::class, 'forget'])->name('forget');
});
// Plans, payments, invoices and codes (Sprint 7C). Never behind the paywall itself.
Route::middleware(['auth:sanctum', 'student:consented'])->prefix('billing')->name('api.billing.')->group(function () {
    Route::get('/', [BillingController::class, 'status'])->name('status');
    Route::get('packages', [BillingController::class, 'packages'])->name('packages');
    Route::post('checkout', [BillingController::class, 'checkout'])->middleware('throttle:test-start')->name('checkout');
    Route::get('payments/{payment}', [BillingController::class, 'payment'])->name('payment');
    Route::get('invoices', [BillingController::class, 'invoices'])->name('invoices');
    Route::get('invoices/{invoice}/link', [BillingController::class, 'invoiceLink'])->name('invoice.link');
    Route::post('redeem', [BillingController::class, 'redeem'])->middleware('throttle:redeem')->name('redeem');
    Route::post('cancel', [BillingController::class, 'cancel'])->name('cancel');
    Route::get('invite', [BillingController::class, 'referrals'])->name('invite');
});
// Sprint 9B: sharing study days with the partner that sent the student (off unless the student turns it on).
Route::middleware(['auth:sanctum', 'student:consented'])->prefix('partner-share')->name('api.partner-share.')->group(function () {
    Route::get('/', [PartnerShareController::class, 'show'])->name('show');
    Route::post('/', [PartnerShareController::class, 'update'])->middleware('throttle:redeem')->name('update');
});
// The checkout page's success call (signed link) and Razorpay's webhook (signed body).
Route::post('pay/{payment}/confirm', [PayController::class, 'confirm'])->middleware(['signed', 'throttle:test-start'])->name('pay.confirm');
Route::post('webhooks/razorpay', [PayController::class, 'webhook'])->name('webhooks.razorpay');
Route::post('webhooks/razorpayx', [PayController::class, 'payoutWebhook'])->name('webhooks.razorpayx'); // Sprint 9D
// Parents' WhatsApp replies (Sprint 7D): Meta's handshake and signed deliveries.
Route::get('webhooks/whatsapp', [WhatsappWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('webhooks/whatsapp', [WhatsappWebhookController::class, 'receive'])->middleware('throttle:120,1')->name('webhooks.whatsapp');
// What the student shares with their parent (Sprint 7D).
Route::middleware(['auth:sanctum', 'student:consented'])->name('api.parent.')->group(function () {
    Route::get('parent', [ParentShareController::class, 'show'])->name('show');
    Route::post('parent/share-marks', [ParentShareController::class, 'update'])->name('share');
});

// Model files load inside the 3D view, which cannot send the app's token: a signed link instead.
Route::get('paper/{attempt}/questions.pdf', [PaperTestController::class, 'questions'])->middleware('signed')->name('api.paper.questions');
Route::get('paper/{attempt}/sheet.pdf', [PaperTestController::class, 'sheet'])->middleware('signed')->name('api.paper.sheet');
Route::get('models/{model}.glb', [LessonController::class, 'model'])->middleware('signed')->name('api.lessons.model');

// Sprint 10A: the student's classes at their college (joining needs their agreement, and a parent's for under-18s).
Route::middleware(['auth:sanctum', 'student:consented'])->prefix('college')->name('api.college.')->group(function () {
    Route::get('/', [CollegeController::class, 'index'])->name('index');
    Route::get('tests', [CollegeController::class, 'tests'])->name('tests');
    Route::post('lab', [CollegeController::class, 'joinLab'])->middleware('throttle:redeem')->name('lab.join');
    Route::get('tests/{test}', [CollegeController::class, 'showTest'])->name('tests.show');
    Route::post('tests/{test}/start', [CollegeController::class, 'startTest'])->middleware(['access', 'throttle:test-start'])->name('tests.start');
    Route::get('mentor', [CollegeController::class, 'mentor'])->name('mentor');
    Route::get('sponsor', [CollegeController::class, 'sponsor'])->name('sponsor');
    Route::post('sponsor/thanks', [CollegeController::class, 'thank'])->middleware('throttle:redeem')->name('sponsor.thanks');
    Route::post('mentor/request', [CollegeController::class, 'requestMentor'])->middleware('throttle:redeem')->name('mentor.request');
    Route::post('mentor/goals/{message}', [CollegeController::class, 'goal'])->middleware('throttle:redeem')->name('mentor.goal');
    Route::post('{member}', [CollegeController::class, 'act'])->middleware('throttle:redeem')->name('act');
});

// Sprint 10D: study groups (college, open and friends). No free-text chat unless HQ switches it on for friends groups (10F).
Route::middleware(['auth:sanctum', 'student:consented'])->prefix('groups')->name('api.groups.')->controller(GroupController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('throttle:redeem')->name('store');
    Route::post('join', 'join')->middleware('throttle:redeem')->name('join');
    Route::get('{group}', 'show')->name('show');
    Route::post('{group}/posts', 'post')->middleware('throttle:60,1')->name('post');
    Route::post('{group}/studying', 'studying')->name('studying');
    Route::post('{group}/goal', 'goal')->name('goal');
    Route::get('{group}/challenge', 'challenge')->name('challenge');
    Route::post('{group}/challenge', 'answer')->middleware('throttle:60,1')->name('answer');
    Route::post('{group}/report', 'report')->middleware('throttle:redeem')->name('report');
    Route::post('{group}/block', 'block')->name('block');
    Route::post('{group}/leave', 'leave')->name('leave');
});

// Sprint 12A/B: wellbeing (private to the student), Saathi and call-backs.
Route::middleware(['auth:sanctum', 'student:consented', 'own-device'])->prefix('wellbeing')->name('api.wellbeing.')->controller(WellbeingController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('checkin', 'checkin')->middleware('throttle:20,1')->name('checkin');
    Route::post('light', 'light')->name('light');
    Route::post('share', 'share')->name('share');
    Route::post('callback', 'callback')->middleware('throttle:10,60')->name('callback');
    Route::post('encouragements/{encouragement}/seen', 'seen')->name('seen');
    Route::get('saathi', 'saathi')->name('saathi');
    Route::post('saathi', 'say')->middleware('throttle:20,1')->name('say');
    Route::delete('saathi', 'clear')->name('clear');
    // Sprint 12D: booking a counsellor.
    Route::get('counselling', 'counselling')->name('counselling');
    Route::post('counselling', 'book')->middleware('throttle:10,1')->name('book');
    Route::post('counselling/{session}/reschedule', 'reschedule')->middleware('throttle:10,1')->name('reschedule');
    Route::post('counselling/{session}/cancel', 'cancel')->name('cancel');
    Route::get('counselling/{session}/chat', 'chat')->name('chat');
    Route::post('counselling/{session}/chat', 'chatSay')->middleware('throttle:30,1')->name('chat.say');
});

// Sprint 15A: crash, error, slow-screen and failed-sync reports from the app (also before sign-in).
Route::post('client-reports', [ClientReportController::class, 'store'])->middleware('throttle:client-report')->name('api.client_reports');

// Sprint 22: from exam to college seat (free for every student). 22A: certificates ready early.
Route::middleware(['auth:sanctum', 'student:consented'])->prefix('admission')->name('api.admission.')->controller(AdmissionController::class)->group(function () {
    Route::get('certificates', 'certificates')->name('certificates');
    Route::put('certificates/answers', 'answers')->middleware('throttle:30,1')->name('certificates.answers');
    Route::put('certificates/{item}', 'status')->middleware('throttle:60,1')->name('certificates.status');
    Route::post('certificates/parent', 'sendToParent')->middleware('throttle:3,1440')->name('certificates.parent');
    // 22B: counselling guides, the student's calendar and the choice-filling practice.
    Route::get('guides', 'guides')->name('guides');
    Route::get('guides/{guide}', 'guide')->whereIn('guide', ['kea', 'mcc', 'josaa', 'csab'])->name('guide');
    Route::get('practice', 'practice')->name('practice');
    Route::post('practice', 'allot')->middleware('throttle:30,1')->name('practice.allot');
    // 22C: after results and the college predictor.
    Route::get('results', 'results')->name('results');
    Route::put('results', 'saveResult')->middleware('throttle:30,1')->name('results.save');
    Route::get('predict', 'predict')->middleware('throttle:60,1')->name('predict');
    // 22D: the scholarship finder.
    Route::get('scholarships', 'scholarships')->name('scholarships');
    Route::put('scholarships/{scholarship}', 'markScholarship')->middleware('throttle:60,1')->name('scholarships.mark');
    // 22E: the free talent search with light proctoring.
    Route::get('talent', 'talent')->name('talent');
    Route::post('talent/{search}/start', 'startTalent')->middleware('throttle:test-start')->name('talent.start');
    Route::post('talent/away/{test}', 'talentAway')->middleware('throttle:120,1')->name('talent.away');
});

// Sprint 23: colleges and community. 23A: question of the day and WhatsApp choices.
Route::middleware(['auth:sanctum', 'student:consented'])->prefix('community')->name('api.community.')->controller(CommunityController::class)->group(function () {
    Route::get('qotd', 'qotd')->name('qotd');
    Route::post('qotd/{question}', 'answerQotd')->middleware('throttle:30,1')->name('qotd.answer');
    Route::get('whatsapp', 'whatsapp')->name('whatsapp');
    Route::put('whatsapp', 'saveWhatsapp')->middleware('throttle:20,1')->name('whatsapp.save');
    // 23B: college sessions and doubts sent before.
    Route::get('sessions', 'sessions')->name('sessions');
    Route::post('sessions/{session}/doubts', 'askSession')->middleware('throttle:20,1')->name('sessions.ask');
    // 23C: your batch this week (challenge, shout-outs, badges).
    Route::get('batch', 'batch')->name('batch');
    Route::put('shoutouts', 'shoutouts')->middleware('throttle:20,1')->name('shoutouts');
    // 23E: alumni mentors from the same districts.
    Route::get('alumni', 'alumni')->name('alumni');
    Route::put('district', 'district')->middleware('throttle:20,1')->name('district');
    Route::post('alumni/{mentor}', 'askAlumni')->middleware('throttle:10,1')->name('alumni.ask');
});
