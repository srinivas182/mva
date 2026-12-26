<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Partner\BatchController;
use App\Http\Controllers\Partner\CollegeStudentController;
use App\Http\Controllers\Partner\MentorController;
use App\Http\Controllers\Partner\PayoutController;
use App\Http\Controllers\Partner\PortalController;
use App\Http\Controllers\Partner\PrincipalController;
use App\Http\Controllers\Partner\SeatController;
use App\Http\Controllers\Partner\SponsorController;
use App\Http\Controllers\PartnerPublicController;
use App\Http\Controllers\PayController;
use App\Http\Controllers\PayPlansController;
use App\Http\Controllers\PilotParentController;
use App\Http\Controllers\SiteController;
use App\Models\Question;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// Public website (Sprint 4D): the locked v4 landing page, built from blocks.
Route::get('/', [SiteController::class, 'home'])->name('home');

// Sprint 7C: the hosted checkout page and invoice PDFs, both behind short-lived signed links.
Route::get('pay/{payment}', [PayController::class, 'show'])->whereNumber('payment')->middleware('signed')->name('pay.show');
// Sprint 9A: website-only payments. The signed link is sent by WhatsApp or SMS; the app never links here.
Route::get('pay/s/{student}', [PayPlansController::class, 'show'])->middleware('signed')->name('pay.plans');
Route::post('pay/s/{student}', [PayPlansController::class, 'start'])->middleware(['signed', 'throttle:10,1'])->name('pay.plans.start');
Route::get('pay/done', [PayPlansController::class, 'done'])->name('pay.done');
// Sprint 13: a contributor's figure inside a question (signed link sent with the question).
Route::get('figures/{question}', function (Question $question) {
    abort_unless($question->figure_path && Storage::disk('local')->exists($question->figure_path), 404);

    return Storage::disk('local')->response($question->figure_path, null, ['Cache-Control' => 'private, max-age=604800']);
})->middleware('signed')->name('figures.show');
Route::get('invoices/{invoice}.pdf', [PayController::class, 'invoice'])->middleware('signed')->name('invoices.pdf');

Route::middleware(['auth', 'two-factor', 'audit'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

// Sprint 9B: partners — applying on the website, the code link students open, a parent's yes to sharing, and the portal.
Route::post('partners/apply', [PartnerPublicController::class, 'apply'])->middleware('throttle:5,10')->name('partners.apply');
Route::get('j/{code}', [PartnerPublicController::class, 'join'])->where('code', '[A-Za-z0-9]{4,16}')->middleware('throttle:60,1')->name('join');
Route::get('s/{code}', [PartnerPublicController::class, 'seat'])->where('code', 'SEAT-[A-Z0-9]{4}-[A-Z0-9]{4}')->middleware('throttle:60,1')->name('seat');
Route::get('partner-share/{share}', [PartnerPublicController::class, 'share'])->middleware('signed')->name('partner-share.show');
Route::post('partner-share/{share}', [PartnerPublicController::class, 'answer'])->middleware(['signed', 'throttle:10,1'])->name('partner-share.answer');
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'partner'])->prefix('partner')->name('partner.')->controller(PortalController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('students', 'students')->name('students');
    Route::get('codes', 'codes')->name('codes');
    Route::get('poster', 'poster')->name('poster');
    Route::get('terms', 'terms')->name('terms');
    Route::post('terms', 'acceptTerms')->name('terms.accept');
    Route::middleware('can:partner-money')->group(function () {
        Route::get('team', 'team')->name('team');
        Route::post('team', 'addStaff')->name('team.store');
        Route::post('team/{user}/link', 'resend')->name('team.link');
        Route::delete('team/{user}', 'removeStaff')->name('team.destroy');
    });
});

// Sprint 13: contributors (subject experts and partner college lecturers).
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:contribute'])->prefix('contribute')->name('contribute.')->controller(App\Http\Controllers\Contribute\PortalController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('throttle:20,10')->name('store');
    Route::get('me', 'me')->name('me');
    Route::post('me', 'profile')->name('profile');
    Route::get('{contribution}', 'show')->whereNumber('contribution')->name('show');
    Route::post('{contribution}/submit', 'submit')->whereNumber('contribution')->name('submit');
    Route::post('items/{item}', 'updateItem')->name('items.update');
    Route::post('items/{item}/remove', 'removeItem')->name('items.remove');
});

require __DIR__.'/content.php';
require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Sprint 8B: pages made in the page builder (/about, /fees …). Registered as the fallback, so it never hides an app route.
Route::fallback([SiteController::class, 'fallback']);

// Sprint 9C: seats in the partner portal.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'partner'])->prefix('partner/seats')->name('partner.seats')->controller(SeatController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('assign', 'assign')->name('.assign');
    Route::post('print', 'print')->name('.print');
    Route::post('{seat}/take-back', 'takeBack')->name('.take-back');
    Route::middleware('can:partner-money')->group(function () {
        Route::post('quote', 'quote')->name('.quote');
        Route::post('orders', 'order')->middleware('throttle:10,1')->name('.order');
        Route::get('orders/{order}/proforma', 'proforma')->name('.proforma');
        Route::get('orders/{order}/invoice.pdf', 'invoice')->name('.invoice');
    });
});

// Sprint 9D: the partner owner's KYC, payouts and statements.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'partner', 'can:partner-money'])->prefix('partner/payouts')->name('partner.payouts')->controller(PayoutController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('kyc', 'kyc')->middleware('throttle:10,1')->name('.kyc');
    Route::get('statement/{year}.csv', 'statement')->whereNumber('year')->name('.statement');
});

// Sprint 10A: the college's batches (owner and staff), and a parent's yes to a class.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'partner'])->prefix('partner/batches')->name('partner.batches.')->controller(BatchController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{batch}', 'show')->name('show');
    Route::put('{batch}', 'update')->name('update');
    Route::post('{batch}/students', 'add')->name('add');
    Route::delete('{batch}/students/{member}', 'remove')->name('remove');
});
// Sprint 15C: a parent's pilot feedback, from a signed link the student shares.
Route::get('pilot-feedback/{pilot}/{student}', [PilotParentController::class, 'show'])->middleware('signed')->name('pilot.parent');
Route::post('pilot-feedback/{pilot}/{student}', [PilotParentController::class, 'store'])->middleware(['signed', 'throttle:10,1'])->name('pilot.parent.store');
Route::get('batch-consent/{member}', [PartnerPublicController::class, 'batchConsent'])->middleware('signed')->name('batch-consent.show');
Route::post('batch-consent/{member}', [PartnerPublicController::class, 'batchAnswer'])->middleware(['signed', 'throttle:10,1'])->name('batch-consent.answer');

// Sprint 12C/D: the counsellor portal.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:counsellor'])->prefix('counsellor')->name('counsellor.')->controller(App\Http\Controllers\Counsellor\PortalController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('duty', 'duty')->name('duty');
    Route::post('flags/{flag}/acknowledge', 'acknowledge')->name('acknowledge');
    Route::post('flags/{flag}/close', 'close')->name('close');
    Route::post('flags/{flag}/parent', 'parent')->middleware('throttle:10,1')->name('parent');
    Route::get('students/{student}', 'student')->name('student');
    Route::post('students/{student}/call', 'call')->middleware('throttle:10,1')->name('call');
    Route::post('students/{student}/notes', 'note')->name('note');
    Route::post('referrals/{referral}', 'referral')->name('referral');
    Route::get('availability', 'availability')->name('availability');
    Route::post('availability', 'saveAvailability')->name('availability.save');
    Route::get('sessions/{session}', 'session')->name('session');
    Route::post('sessions/{session}', 'sessionAction')->name('session.action');
    Route::post('sessions/{session}/chat', 'chatSay')->middleware('throttle:30,1')->name('session.chat');
});

// Sprint 11: sponsors (organisations and CSR) and the college confirming its students.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'partner'])->prefix('partner/sponsor')->name('partner.sponsor')->controller(SponsorController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store')->name('.store');
    Route::post('{sponsorship}/top-up', 'topUp')->name('.top-up');
    Route::get('{sponsorship}/report', 'report')->name('.report');
    Route::get('{sponsorship}/certificate', 'certificate')->name('.certificate');
    Route::get('{sponsorship}/report.csv', 'csv')->name('.csv');
});
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'partner'])->prefix('partner/college-students')->name('partner.college-students')->controller(CollegeStudentController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'upload')->middleware('throttle:20,1')->name('.upload');
    Route::post('{student}/confirm', 'confirm')->name('.confirm');
    Route::post('{student}/remove', 'remove')->name('.remove');
});

// Sprint 23D: the principal's dashboard and printable monthly report.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'partner'])->prefix('partner/report')->name('partner.report')->controller(PrincipalController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('pdf', 'pdf')->middleware('throttle:20,1')->name('.pdf');
    Route::post('lab-code', 'labCode')->middleware('throttle:10,1')->name('.lab_code');
});

// Sprint 10C: the college gives mentors their caseloads; the mentor dashboard.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'partner'])->prefix('partner/mentors')->name('partner.mentors.')->controller(MentorController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('share-out', 'shareOut')->name('share-out');
    Route::post('assign', 'assign')->name('assign');
});
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:mentor'])->prefix('mentor')->name('mentor.')->controller(App\Http\Controllers\Mentor\PortalController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('students/{student}', 'student')->name('student');
    Route::post('students/{student}/send', 'send')->middleware('throttle:30,1')->name('send');
    Route::post('students/{student}/checkin', 'checkin')->name('checkin');
    Route::post('students/{student}/refer', 'refer')->middleware('throttle:10,1')->name('refer');
    Route::post('alerts/{alert}/done', 'alertDone')->name('alert.done'); // Sprint 15B
    Route::post('alumni-requests/{alumniRequest}', 'answerAlumni')->name('alumni.answer'); // Sprint 23E
});

// Sprint 10B: the faculty portal (a college's lecturers).
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:faculty'])->prefix('faculty')->name('faculty.')->controller(App\Http\Controllers\Faculty\PortalController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('batches/{batch}', 'batch')->name('batch');
    Route::get('doubts', 'doubts')->name('doubts'); // Sprint 20D
    Route::post('doubts/{doubt}/answer', 'answerDoubt')->middleware('throttle:30,1')->name('doubts.answer');
    Route::get('batches/{batch}/students/{student}', 'student')->name('student');
    Route::post('batches/{batch}/alerts/{alert}/done', 'alertDone')->name('alert.done'); // Sprint 15B
    Route::post('pilots/{pilot}/feedback', 'pilotFeedback')->middleware('throttle:10,1')->name('pilot.feedback'); // Sprint 15C
    Route::post('batches/{batch}/focus', 'focus')->name('focus');
    Route::post('batches/{batch}/trap', 'trap')->name('trap');
    Route::post('batches/{batch}/qotd', 'qotd')->name('qotd'); // Sprint 23A
    Route::post('batches/{batch}/sessions', 'storeSession')->name('sessions.store'); // Sprint 23B
    Route::post('session-doubts/{doubt}', 'answerSessionDoubt')->middleware('throttle:60,1')->name('sessions.doubt');
    Route::post('sessions/{session}/finish', 'finishSession')->name('sessions.finish');
    Route::post('batches/{batch}/tests', 'storeTest')->name('tests.store');
    Route::post('batches/{batch}/lab', 'storeLab')->name('lab.store');
    Route::post('batches/{batch}/paper', 'storePaper')->name('paper.store');
    Route::get('batches/{batch}/tests/{test}/paper.pdf', 'paperPdf')->name('paper.pdf');
    Route::get('batches/{batch}/tests/{test}/sheets.pdf', 'sheetsPdf')->name('paper.sheets');
    Route::post('batches/{batch}/tests/{test}/scan', 'scan')->middleware('throttle:30,10')->name('paper.scan');
    Route::post('batches/{batch}/tests/{test}/sheets/{sheet}', 'confirmSheet')->name('paper.confirm');
    Route::post('batches/{batch}/tests/{test}/start', 'startLab')->name('lab.start');
    Route::get('batches/{batch}/tests/{test}', 'results')->name('tests.show');
    Route::post('batches/{batch}/students/{student}/refer', 'refer')->middleware('throttle:10,1')->name('refer');
});
