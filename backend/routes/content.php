<?php

use App\Http\Controllers\GateController;
use App\Http\Controllers\Hq\AdmissionController;
use App\Http\Controllers\Hq\AuditController;
use App\Http\Controllers\Hq\BillingController as HqBillingController;
use App\Http\Controllers\Hq\CollegeSettingsController;
use App\Http\Controllers\Hq\ContributionController;
use App\Http\Controllers\Hq\CounsellorController;
use App\Http\Controllers\Hq\CounsellorReferralController;
use App\Http\Controllers\Hq\EconomicsController;
use App\Http\Controllers\Hq\ExamChecklistController;
use App\Http\Controllers\Hq\ExamController;
use App\Http\Controllers\Hq\ExamDayController;
use App\Http\Controllers\Hq\GenerationController;
use App\Http\Controllers\Hq\GlossaryController;
use App\Http\Controllers\Hq\GroupController;
use App\Http\Controllers\Hq\IntegrationController;
use App\Http\Controllers\Hq\ItemsController;
use App\Http\Controllers\Hq\LanguageController;
use App\Http\Controllers\Hq\MentorController;
use App\Http\Controllers\Hq\MisuseController;
use App\Http\Controllers\Hq\OutcomeController;
use App\Http\Controllers\Hq\ParentController as HqParentController;
use App\Http\Controllers\Hq\PastPaperController;
use App\Http\Controllers\Hq\PatternCatalogueController;
use App\Http\Controllers\Hq\PayoutController;
use App\Http\Controllers\Hq\PilotController;
use App\Http\Controllers\Hq\PlannerController;
use App\Http\Controllers\Hq\PromiseController;
use App\Http\Controllers\Hq\ReferralController as HqReferralController;
use App\Http\Controllers\Hq\ReportController;
use App\Http\Controllers\Hq\SecurityController;
use App\Http\Controllers\Hq\SiteBuilderController;
use App\Http\Controllers\Hq\SponsorController;
use App\Http\Controllers\Hq\StudentController;
use App\Http\Controllers\Hq\SupplyController;
use App\Http\Controllers\Hq\SyllabusImportController;
use App\Http\Controllers\Hq\SystemController;
use App\Http\Controllers\Hq\TargetsController;
use App\Http\Controllers\Hq\TeacherController;
use App\Http\Controllers\Hq\TeamController;
use App\Http\Controllers\Hq\TestSettingsController;
use App\Http\Controllers\Hq\TopicController;
use App\Http\Controllers\Hq\VisualsController;
use App\Http\Controllers\Media\LessonSceneController;
use App\Http\Controllers\Media\LessonVideoController;
use App\Http\Controllers\Media\MediaSettingsController;
use App\Http\Controllers\Media\ModelLibraryController;
use App\Http\Controllers\Media\VideoTestController;
use App\Http\Controllers\ParentConsentController;
use App\Http\Controllers\PlayTestController;
use App\Http\Controllers\Review\DoubtQueueController;
use App\Http\Controllers\Review\NcertController;
use App\Http\Controllers\Review\ReviewController;
use App\Http\Controllers\Review\TemplateController;
use App\Http\Controllers\Studio\StudioController;
use App\Http\Controllers\Studio\StudioWorkController;
use Illuminate\Support\Facades\Route;

/*
| Content pipeline (Sprint 1): HQ sets up exams, syllabi and past papers and runs generation;
| subject experts review everything before it can reach students.
*/

Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:manage-content'])->prefix('hq')->name('hq.')->group(function () {
    Route::get('exams', [ExamController::class, 'index'])->name('exams.index');
    Route::post('exams', [ExamController::class, 'store'])->name('exams.store');
    Route::get('exams/{exam}', [ExamController::class, 'show'])->name('exams.show');
    Route::get('exams/{exam}/patterns', PatternCatalogueController::class)->name('exams.patterns');

    Route::post('exams/{exam}/syllabus', [SyllabusImportController::class, 'store'])->name('syllabus-imports.store');
    Route::get('syllabus-imports/{syllabusImport}', [SyllabusImportController::class, 'show'])->name('syllabus-imports.show');
    Route::put('syllabus-imports/{syllabusImport}', [SyllabusImportController::class, 'update'])->name('syllabus-imports.update');
    Route::post('syllabus-imports/{syllabusImport}/confirm', [SyllabusImportController::class, 'confirm'])->name('syllabus-imports.confirm');

    Route::get('topics/{topic}', [TopicController::class, 'show'])->name('topics.show');
    Route::post('topics/{topic}/link', [TopicController::class, 'link'])->name('topics.link');
    Route::post('topics/{topic}/unlink', [TopicController::class, 'unlink'])->name('topics.unlink');
    Route::post('topics/{topic}/concept-map', [TopicController::class, 'conceptMap'])->middleware(['feature:content_ai', 'throttle:10,1'])->name('topics.concept-map');
    Route::post('generation', [GenerationController::class, 'store'])->middleware('feature:content_ai')->name('generation.store');

    Route::get('exams/{exam}/papers', [PastPaperController::class, 'index'])->name('papers.index');
    Route::post('exams/{exam}/papers', [PastPaperController::class, 'store'])->middleware('feature:content_ai')->name('papers.store');
    Route::get('papers/{pastPaper}', [PastPaperController::class, 'show'])->name('papers.show');
    Route::post('papers/{pastPaper}/retag', [PastPaperController::class, 'retag'])->middleware('feature:content_ai')->name('papers.retag');
    Route::put('past-questions/{pastQuestion}', [PastPaperController::class, 'updateQuestion'])->name('past-questions.update');
    Route::post('papers/{pastPaper}/solve', [PastPaperController::class, 'solve'])->middleware('feature:content_ai')->name('papers.solve');
    Route::put('past-questions/{pastQuestion}/solution', [PastPaperController::class, 'approveSolution'])->name('past-questions.solution');
});

Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:review-content'])->prefix('review')->name('review.')->group(function () {
    Route::get('/', [ReviewController::class, 'index'])->name('index');
    Route::get('questions/{question}', [ReviewController::class, 'showQuestion'])->name('questions.show');
    Route::post('questions/{question}/decision', [ReviewController::class, 'decideQuestion'])->name('questions.decide');
    Route::put('questions/{question}', [ReviewController::class, 'updateQuestion'])->name('questions.update');
    Route::post('questions/{question}/scene', [ReviewController::class, 'questionScene'])->name('questions.scene');
    // Sprint 19D: NCERT references (page and lines, never the text).
    Route::post('questions/{question}/ncert', [NcertController::class, 'store'])->name('questions.ncert');
    Route::post('ncert/{ref}/approve', [NcertController::class, 'approve'])->name('ncert.approve');
    Route::delete('ncert/{ref}', [NcertController::class, 'destroy'])->name('ncert.destroy');
    Route::get('items/{item}', [ReviewController::class, 'showItem'])->name('items.show');
    Route::post('items/{item}/decision', [ReviewController::class, 'decideItem'])->name('items.decide');
    Route::put('items/{item}', [ReviewController::class, 'updateItem'])->name('items.update');
    Route::get('doubts', [DoubtQueueController::class, 'index'])->name('doubts.index');
    Route::get('doubts/{doubt}/photo', [DoubtQueueController::class, 'photo'])->name('doubts.photo');
    Route::post('doubts/{doubt}/answer', [DoubtQueueController::class, 'answer'])->name('doubts.answer');
    // Sprint 16A: parametric templates (reviewed once; variants worked out by MVA's calculator).
    Route::post('questions/{question}/template', [TemplateController::class, 'fromQuestion'])->middleware('throttle:10,1')->name('questions.template');
    Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::get('templates/{template}', [TemplateController::class, 'show'])->name('templates.show');
    Route::put('templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
    Route::get('templates/{template}/preview', [TemplateController::class, 'preview'])->name('templates.preview');
    Route::post('templates/{template}/approve', [TemplateController::class, 'approve'])->name('templates.approve');
    Route::post('templates/{template}/generate', [TemplateController::class, 'generate'])->middleware('throttle:20,1')->name('templates.generate');
    Route::post('templates/{template}/retire', [TemplateController::class, 'retire'])->name('templates.retire');
});

/*
| Sprint 2A: voice settings (Sprint 27: Sarvam first, no presenter), 3D model library and CGTrader shopping list.
*/

Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:manage-content'])->prefix('hq')->name('hq.')->group(function () {
    Route::get('media', [MediaSettingsController::class, 'show'])->name('media.show');
    Route::post('media/voice', [MediaSettingsController::class, 'saveVoice'])->name('media.voice');
    Route::post('media/kannada', [MediaSettingsController::class, 'saveKannada'])->name('media.kannada'); // Sprint 24E
    Route::post('media/integrations/{integration}/test-voice', [MediaSettingsController::class, 'testVoice'])->name('media.voice.test');

    Route::get('model-shopping', [ModelLibraryController::class, 'shopping'])->name('models.shopping');
    Route::post('model-shopping/refresh', [ModelLibraryController::class, 'refresh'])->name('models.shopping.refresh');
    Route::post('model-shopping/{modelRequest}/generated', [ModelLibraryController::class, 'generated'])->name('models.shopping.generated');
    Route::post('model-shopping/quota', [ModelLibraryController::class, 'quota'])->name('models.shopping.quota');
});

Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:review-content'])->prefix('models')->name('models.')->group(function () {
    Route::get('/', [ModelLibraryController::class, 'index'])->name('index');
    Route::post('/', [ModelLibraryController::class, 'store'])->name('store');
    Route::get('{model}', [ModelLibraryController::class, 'show'])->name('show');
    Route::get('{model}/file', [ModelLibraryController::class, 'file'])->name('file');
    Route::get('{model}/preview/{view}', [ModelLibraryController::class, 'preview'])->whereIn('view', ['front', 'side', 'top', 'three_quarter'])->name('preview');
    Route::post('{model}/review', [ModelLibraryController::class, 'review'])->name('review');
    Route::put('{model}/licence', [ModelLibraryController::class, 'licence'])->name('licence'); // Sprint 16D
});

/*
| Sprint 2B: lessons and their 3D scenes (builder). HQ edits; subject experts review.
*/

Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:review-content'])->prefix('lessons')->name('lessons.')->group(function () {
    Route::get('/', [LessonSceneController::class, 'index'])->name('index');
    Route::get('{item}', [LessonSceneController::class, 'show'])->name('show');
    Route::post('{item}/draft', [LessonSceneController::class, 'draft'])->middleware('feature:content_ai')->name('draft');
    Route::get('{item}/scenes/{index}', [LessonSceneController::class, 'builder'])->whereNumber('index')->name('builder');
    Route::put('{item}/scenes/{index}', [LessonSceneController::class, 'save'])->whereNumber('index')->name('save');
    Route::post('{item}/scenes/{index}/submit', [LessonSceneController::class, 'submit'])->whereNumber('index')->name('submit');
    Route::post('{item}/scenes/{index}/decision', [LessonSceneController::class, 'decide'])->whereNumber('index')->name('decide');
    Route::post('{item}/video', [LessonVideoController::class, 'build'])->middleware('feature:narration')->name('video.build');
    Route::post('{item}/trap-clips', [LessonVideoController::class, 'buildTraps'])->middleware('feature:narration')->name('traps.build');
});

/*
| Sprint 2C: lesson videos and trap clips — watch, note, approve.
*/

Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:review-content'])->prefix('videos')->name('videos.')->group(function () {
    Route::get('{video}', [LessonVideoController::class, 'show'])->name('show');
    Route::post('{video}/submit', [LessonVideoController::class, 'submit'])->name('submit');
    Route::post('{video}/notes', [LessonVideoController::class, 'note'])->name('notes.store');
    Route::post('{video}/notes/{note}/resolve', [LessonVideoController::class, 'resolve'])->name('notes.resolve');
    Route::post('{video}/decision', [LessonVideoController::class, 'decide'])->name('decide');
    Route::get('{video}/files/{path}', [LessonVideoController::class, 'file'])->where('path', '.*')->name('file');
});

/*
| Sprint 2D: video provider field test (Bunny Stream vs VdoCipher) and Gate 1.
*/

Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:manage-content'])->prefix('hq/video-test')->name('hq.video-test.')->group(function () {
    Route::get('/', [VideoTestController::class, 'index'])->name('index');
    Route::post('hosts', [VideoTestController::class, 'saveHost'])->name('hosts.save');
    Route::post('hosts/{integration}/test', [VideoTestController::class, 'testHost'])->name('hosts.test');
    Route::post('videos/{video}/publish', [VideoTestController::class, 'publish'])->name('publish');
    Route::post('hostings/{hosting}/refresh', [VideoTestController::class, 'refresh'])->name('refresh');
    Route::post('tests', [VideoTestController::class, 'storeTest'])->name('store');
    Route::get('tests/{test}', [VideoTestController::class, 'show'])->name('show');
    Route::post('tests/{test}/toggle', [VideoTestController::class, 'toggle'])->name('toggle');
    Route::post('costs', [VideoTestController::class, 'saveCosts'])->name('costs');
    Route::post('decision', [VideoTestController::class, 'decide'])->name('decide');
});

// Testers' page: no login; the random link is the key. Rate-limited.
Route::middleware('throttle:120,1')->prefix('t/{code}')->where(['code' => '[a-z0-9]{24}'])->name('playtest.')->group(function () {
    Route::get('/', [PlayTestController::class, 'show'])->name('show');
    Route::get('play/{video}/{provider}', [PlayTestController::class, 'play'])->whereIn('provider', ['bunny', 'vdocipher', 'mva'])->name('play');
    Route::get('hls/{video}/{path}', [PlayTestController::class, 'hls'])->where('path', '.*')->name('hls')->withoutMiddleware('throttle:120,1');
    Route::post('results', [PlayTestController::class, 'store'])->middleware('throttle:30,1')->name('store');
});

Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:review-content'])->prefix('gate')->name('gate.')->group(function () {
    Route::get('/', [GateController::class, 'show'])->name('show');
    Route::post('units/{unit}/score', [GateController::class, 'score'])->name('score');
    Route::middleware('can:manage-content')->group(function () {
        Route::post('units', [GateController::class, 'units'])->name('units');
        Route::post('rates', [GateController::class, 'rates'])->name('rates');
        Route::post('decision', [GateController::class, 'decide'])->name('decide');
    });
});

/*
| Sprint 3A: parent consent page (link sent to the parent's WhatsApp or SMS) and HQ student support.
*/

Route::middleware('throttle:30,1')->prefix('parent-consent/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->name('parent-consent.')->group(function () {
    Route::get('/', [ParentConsentController::class, 'show'])->name('show');
    Route::post('/', [ParentConsentController::class, 'decide'])->name('decide');
    Route::post('withdraw', [ParentConsentController::class, 'withdraw'])->name('withdraw');
});

Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:manage-content'])->prefix('hq/students')->name('hq.students.')->group(function () {
    Route::get('/', [StudentController::class, 'index'])->name('index');
    Route::get('{student}', [StudentController::class, 'show'])->name('show');
    Route::post('{student}/unlock-phone', [StudentController::class, 'unlockPhone'])->name('unlock');
    Route::post('{student}/sign-out', [StudentController::class, 'signOut'])->name('sign-out');
    Route::post('{student}/suspend', [StudentController::class, 'suspend'])->name('suspend');
});

/*
| Sprint 3B: one Integrations page with feature locks, and unit economics.
*/

Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:manage-content'])->prefix('hq')->name('hq.')->group(function () {
    Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    // Sprint 19D: English–Kannada glossary.
    Route::get('glossary', [GlossaryController::class, 'index'])->name('glossary.index');
    Route::post('glossary/units/{unit}/draft', [GlossaryController::class, 'draft'])->middleware(['feature:content_ai', 'throttle:10,1'])->name('glossary.draft');
    Route::put('glossary/{term}', [GlossaryController::class, 'update'])->name('glossary.update');
    Route::delete('glossary/{term}', [GlossaryController::class, 'destroy'])->name('glossary.destroy');
    // Sprint 24D: languages HQ adds, AI drafts, word editing and publishing.
    Route::get('security', [SecurityController::class, 'index'])->name('security.index'); // Sprint 26
    Route::post('security', [SecurityController::class, 'save'])->name('security.save');
    Route::get('languages', [LanguageController::class, 'index'])->name('languages.index');
    Route::post('languages', [LanguageController::class, 'store'])->name('languages.store');
    Route::post('languages/{code}/publish', [LanguageController::class, 'publish'])->name('languages.publish');
    Route::post('languages/{code}/translate', [LanguageController::class, 'translate'])->middleware(['feature:content_ai', 'throttle:10,1'])->name('languages.translate');
    Route::post('languages/{code}/word', [LanguageController::class, 'word'])->name('languages.word');
    // Sprint 18D: the improvement promise.
    Route::get('promise', [PromiseController::class, 'index'])->name('promise.index');
    Route::post('promise/rules', [PromiseController::class, 'rules'])->name('promise.rules');
    Route::post('promise/{claim}/review', [PromiseController::class, 'review'])->name('promise.review');
    // Sprint 17B: dream-college goals.
    Route::get('targets', [TargetsController::class, 'index'])->name('targets.index');
    Route::post('targets', [TargetsController::class, 'store'])->name('targets.store');
    Route::put('targets/{target}', [TargetsController::class, 'update'])->name('targets.update');
    // Sprint 17A: question quality (item analytics, lesson quality, expert learners).
    Route::get('items', [ItemsController::class, 'index'])->name('items.index');
    Route::post('items/rules', [ItemsController::class, 'rules'])->name('items.rules');
    Route::post('items/run', [ItemsController::class, 'run'])->middleware('throttle:3,10')->name('items.run');
    Route::post('items/{question}/restore', [ItemsController::class, 'restore'])->name('items.restore');
    Route::post('items/experts', [ItemsController::class, 'addExpert'])->name('items.experts.add');
    Route::delete('items/experts/{student}', [ItemsController::class, 'removeExpert'])->name('items.experts.remove');
    // Sprint 16C: question supply (freshness buffer and nightly refill).
    Route::get('supply', [SupplyController::class, 'index'])->name('supply.index');
    Route::post('supply/rules', [SupplyController::class, 'rules'])->name('supply.rules');
    Route::post('supply/refill', [SupplyController::class, 'refill'])->middleware('throttle:3,10')->name('supply.refill');
    Route::post('integrations', [IntegrationController::class, 'save'])->name('integrations.save');
    Route::post('integrations/{integration}/test', [IntegrationController::class, 'test'])->name('integrations.test');
    Route::post('integrations/{integration}/toggle', [IntegrationController::class, 'toggle'])->name('integrations.toggle');
    Route::post('integrations/sample-mode', [IntegrationController::class, 'sampleMode'])->name('integrations.sample-mode');
    Route::post('integrations/video-plan', [IntegrationController::class, 'videoPlan'])->name('integrations.video-plan');

    Route::get('teachers', [TeacherController::class, 'index'])->name('teachers.index');
    Route::post('teachers', [TeacherController::class, 'update'])->name('teachers.update');
    Route::get('planner', [PlannerController::class, 'index'])->name('planner.index');
    Route::post('planner', [PlannerController::class, 'update'])->name('planner.update');
    Route::post('planner/practice', [PlannerController::class, 'practice'])->name('planner.practice');
    Route::get('tests', [TestSettingsController::class, 'index'])->name('tests.index');
    Route::post('tests/plan', [TestSettingsController::class, 'plan'])->name('tests.plan');
    Route::post('tests/mastery', [TestSettingsController::class, 'mastery'])->name('tests.mastery');
    Route::post('tests/blueprints/{code}', [TestSettingsController::class, 'blueprint'])->name('tests.blueprint');
    // Sprint 21D: visual score out of 10 per topic and model needs.
    Route::get('visuals', [VisualsController::class, 'index'])->name('visuals.index');
    Route::post('visuals/{topic}', [VisualsController::class, 'update'])->name('visuals.update');
    // Sprint 22: admission (certificates, counselling guides, predictor, scholarships).
    Route::get('admission', [AdmissionController::class, 'index'])->name('admission.index');
    Route::post('admission/certificates/{item}', [AdmissionController::class, 'certificate'])->name('admission.certificate');
    Route::post('admission/events', [AdmissionController::class, 'saveEvent'])->name('admission.events.store');
    Route::post('admission/events/{event}', [AdmissionController::class, 'saveEvent'])->name('admission.events.update');
    Route::delete('admission/events/{event}', [AdmissionController::class, 'deleteEvent'])->name('admission.events.destroy');
    Route::post('admission/closing', [AdmissionController::class, 'importClosing'])->name('admission.closing');
    Route::post('admission/curves', [AdmissionController::class, 'importCurve'])->name('admission.curves');
    Route::get('admission/templates/{name}', [AdmissionController::class, 'template'])->name('admission.template'); // Sprint 25D
    Route::post('admission/scholarships', [AdmissionController::class, 'saveScholarship'])->name('admission.scholarships.store');
    Route::post('admission/scholarships/{scholarship}', [AdmissionController::class, 'saveScholarship'])->name('admission.scholarships.update');
    Route::post('admission/talent', [AdmissionController::class, 'saveTalent'])->name('admission.talent.store');
    Route::post('admission/talent/{search}/{action}', [AdmissionController::class, 'talentAction'])->whereIn('action', ['open', 'close', 'award'])->name('admission.talent.action');
    Route::post('admission/talent-entries/{entry}/clear', [AdmissionController::class, 'clearTalentFlag'])->name('admission.talent.clear');
    Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
    Route::get('team', [TeamController::class, 'index'])->name('team.index');
    Route::post('team', [TeamController::class, 'store'])->name('team.store');
    Route::post('team/{user}', [TeamController::class, 'update'])->name('team.update');
    Route::post('team/{user}/link', [TeamController::class, 'resend'])->name('team.link');
    Route::delete('team/{user}', [TeamController::class, 'destroy'])->name('team.destroy');
    Route::get('site', [SiteBuilderController::class, 'index'])->name('site.index');
    Route::post('site', [SiteBuilderController::class, 'store'])->name('site.store');
    Route::post('site/settings', [SiteBuilderController::class, 'settings'])->name('site.settings');
    Route::post('site/draft', [SiteBuilderController::class, 'draft'])->middleware('throttle:20,1')->name('site.draft');
    Route::post('site/images', [SiteBuilderController::class, 'upload'])->name('site.images');
    Route::get('site/versions/{version}/preview', [SiteBuilderController::class, 'preview'])->name('site.preview');
    Route::post('site/versions/{version}', [SiteBuilderController::class, 'save'])->name('site.save');
    Route::post('site/versions/{version}/submit', [SiteBuilderController::class, 'submit'])->name('site.submit');
    Route::post('site/versions/{version}/approve', [SiteBuilderController::class, 'approve'])->name('site.approve');
    Route::post('site/versions/{version}/send-back', [SiteBuilderController::class, 'sendBack'])->name('site.send-back');
    Route::post('site/versions/{version}/revert', [SiteBuilderController::class, 'revert'])->name('site.revert');
    Route::post('site/{slug}/unpublish', [SiteBuilderController::class, 'unpublish'])->name('site.unpublish');
    Route::get('site/{slug}', [SiteBuilderController::class, 'edit'])->name('site.edit');
    Route::get('referrals', [HqReferralController::class, 'index'])->name('referrals.index');
    Route::post('referrals/settings', [HqReferralController::class, 'settings'])->name('referrals.settings');
    Route::post('referrals/partners', [HqReferralController::class, 'savePartner'])->name('referrals.partners.store');
    Route::post('referrals/partners/{partner}', [HqReferralController::class, 'savePartner'])->name('referrals.partners.update');
    Route::post('referrals/partners/{partner}/payout', [HqReferralController::class, 'payout'])->name('referrals.partners.payout');
    Route::post('referrals/applications/{application}/approve', [HqReferralController::class, 'approve'])->name('referrals.applications.approve');
    Route::post('referrals/applications/{application}/decline', [HqReferralController::class, 'decline'])->name('referrals.applications.decline');
    // Sprint 12C: counsellors and wellbeing settings.
    Route::get('counsellors', [CounsellorController::class, 'index'])->name('counsellors.index');
    Route::post('counsellors', [CounsellorController::class, 'store'])->name('counsellors.store');
    Route::post('counsellors/settings', [CounsellorController::class, 'settings'])->name('counsellors.settings');
    Route::post('counsellors/{user}/verify', [CounsellorController::class, 'verify'])->name('counsellors.verify');
    Route::put('counsellors/{user}', [CounsellorController::class, 'update'])->name('counsellors.update');
    Route::delete('counsellors/{user}', [CounsellorController::class, 'destroy'])->name('counsellors.destroy');
    // Sprint 11: sponsors and sponsored colleges.
    Route::get('sponsors', [SponsorController::class, 'index'])->name('sponsors.index');
    Route::put('sponsors/colleges/{partner}', [SponsorController::class, 'college'])->name('sponsors.college');
    Route::post('sponsors/{sponsorship}/link', [SponsorController::class, 'link'])->name('sponsors.link');
    Route::post('sponsors/{sponsorship}/cancel', [SponsorController::class, 'cancel'])->name('sponsors.cancel');
    // Sprint 10F: the four college rules as settings; MVA mentors.
    Route::get('college-settings', [CollegeSettingsController::class, 'index'])->name('college-settings.index');
    Route::post('college-settings', [CollegeSettingsController::class, 'save'])->name('college-settings.save');
    Route::get('mentors', [MentorController::class, 'index'])->name('mentors.index');
    Route::post('mentors', [MentorController::class, 'store'])->name('mentors.store');
    Route::post('mentors/requests/{mentorRequest}', [MentorController::class, 'assign'])->name('mentors.assign');
    Route::delete('mentors/{user}', [MentorController::class, 'destroy'])->name('mentors.destroy');
    Route::post('mentors/{user}/alumni', [MentorController::class, 'verifyAlumni'])->name('mentors.alumni'); // Sprint 23E
    // Sprint 10D: study groups moderation.
    Route::get('groups', [GroupController::class, 'index'])->name('groups.index');
    Route::post('groups', [GroupController::class, 'store'])->name('groups.store');
    Route::put('groups/{group}', [GroupController::class, 'update'])->name('groups.update');
    Route::post('groups/reports/{report}', [GroupController::class, 'resolve'])->name('groups.resolve');
    Route::post('groups/members/{member}/unhide', [GroupController::class, 'unhide'])->name('groups.unhide');
    // Sprint 10C: counsellor referrals from mentors and lecturers.
    Route::get('counsellor-referrals', [CounsellorReferralController::class, 'index'])->name('counsellor-referrals.index');
    Route::post('counsellor-referrals/{referral}', [CounsellorReferralController::class, 'update'])->name('counsellor-referrals.update');
    // Sprint 9E: misuse alerts.
    Route::get('misuse', [MisuseController::class, 'index'])->name('misuse.index');
    Route::post('misuse/run', [MisuseController::class, 'run'])->name('misuse.run');
    Route::post('misuse/{alert}', [MisuseController::class, 'act'])->name('misuse.act');
    // Sprint 9D: partner payouts.
    Route::get('payouts', [PayoutController::class, 'index'])->name('payouts.index');
    Route::post('payouts/settings', [PayoutController::class, 'settings'])->name('payouts.settings');
    Route::post('payouts/runs', [PayoutController::class, 'createRun'])->name('payouts.runs.store');
    Route::post('payouts/runs/{run}/approve', [PayoutController::class, 'approve'])->name('payouts.runs.approve');
    Route::post('payouts/runs/{run}/razorpayx', [PayoutController::class, 'payX'])->name('payouts.runs.razorpayx');
    Route::post('payouts/items/{item}', [PayoutController::class, 'item'])->name('payouts.items.update');
    Route::get('payouts/tds/{quarter}.csv', [PayoutController::class, 'tds'])->name('payouts.tds');
    Route::get('payouts/partners/{partner}/document', [PayoutController::class, 'document'])->name('payouts.document');
    Route::post('payouts/partners/{partner}/check', [PayoutController::class, 'check'])->name('payouts.check');
    Route::post('payouts/partners/{partner}/verify', [PayoutController::class, 'verify'])->name('payouts.verify');
    Route::post('payouts/partners/{partner}/reject', [PayoutController::class, 'reject'])->name('payouts.reject');
    Route::post('payouts/partners/{partner}/hold', [PayoutController::class, 'holdPartner'])->name('payouts.hold');
    Route::post('seats/{order}/paid', [HqReferralController::class, 'seatsPaid'])->name('seats.paid');
    Route::post('seats/{order}/cancel', [HqReferralController::class, 'seatsCancel'])->name('seats.cancel');
    Route::post('seats/settings', [HqReferralController::class, 'seatSettings'])->name('seats.settings');
    Route::post('referrals/partners/{partner}/owner', [HqReferralController::class, 'owner'])->name('referrals.partners.owner');
    Route::get('referrals/partners/{partner}/statement.csv', [HqReferralController::class, 'statement'])->name('referrals.partners.statement');
    Route::get('parents', [HqParentController::class, 'index'])->name('parents.index');
    Route::post('parents', [HqParentController::class, 'update'])->name('parents.update');
    Route::get('billing', [HqBillingController::class, 'index'])->name('billing.index');
    Route::post('billing/settings', [HqBillingController::class, 'settings'])->name('billing.settings');
    Route::post('billing/preview', [HqBillingController::class, 'preview'])->name('billing.preview');
    Route::post('billing/packages', [HqBillingController::class, 'savePackage'])->name('billing.packages.store');
    Route::post('billing/packages/{package}', [HqBillingController::class, 'savePackage'])->name('billing.packages.update');
    Route::post('billing/codes', [HqBillingController::class, 'codes'])->name('billing.codes');
    Route::get('billing/codes.csv', [HqBillingController::class, 'batchCsv'])->name('billing.codes.csv');
    Route::post('billing/payments/{payment}/refund', [HqBillingController::class, 'refund'])->name('billing.refund');
    Route::get('economics', [EconomicsController::class, 'index'])->name('economics.index');
    Route::post('economics/rates', [EconomicsController::class, 'rates'])->name('economics.rates');
    Route::post('economics/assumptions', [EconomicsController::class, 'assumptions'])->name('economics.assumptions');
});

// Reports from students (Sprint 5E): experts and HQ fix them; HQ sets the publishing switch.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:review-content'])->prefix('hq/reports')->name('hq.reports.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::post('settings', [ReportController::class, 'settings'])->name('settings');
    Route::get('snapshots/{report}', [ReportController::class, 'snapshot'])->name('snapshot');
    Route::post('{type}/{id}', [ReportController::class, 'resolve'])->whereIn('type', ['question', 'scene', 'model', 'item'])->whereNumber('id')->name('resolve');
});

// Contributions (Sprint 13): HQ and subject experts decide; HQ admins set the rules and manage contributors.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:review-content'])->prefix('hq/contributions')->name('hq.contributions.')->controller(ContributionController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('settings', 'settings')->name('settings');
    Route::post('contributors/{user}', 'contributor')->name('contributor');
    Route::get('{item}', 'show')->whereNumber('item')->name('show');
    Route::post('{item}', 'decide')->whereNumber('item')->name('decide');
    Route::post('{item}/recheck', 'recheck')->whereNumber('item')->name('recheck');
    Route::get('{item}/figure', 'figure')->whereNumber('item')->name('figure');
    Route::get('{item}/file', 'file')->whereNumber('item')->name('file');
});

// Mayura Exam Day (Sprint 14C): HQ schedules, moves or cancels.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:manage-content'])->prefix('hq/exam-days')->name('hq.exam_days.')->controller(ExamDayController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::post('schedule', 'schedule')->name('schedule');
    Route::post('{day}/cancel', 'cancel')->name('cancel');
});

// Exam-day checklist and real exam dates (Sprint 14D): drafted from NTA's bulletin, approved by HQ each year.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:manage-content'])->prefix('hq/exam-checklist')->name('hq.exam_checklist.')->controller(ExamChecklistController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::put('{code}', 'update')->name('update');
    Route::post('{code}/approve', 'approve')->name('approve');
    Route::post('{code}/reset', 'reset')->name('reset');
});

// System health (Sprint 15A): checks, issues, backups and the restore drill.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:manage-content'])->prefix('hq/system')->name('hq.system.')->controller(SystemController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('issues/{issue}/resolve', 'resolve')->name('resolve');
    Route::post('backups', 'backup')->name('backup');
    Route::post('backups/{backup}/verify', 'verify')->name('verify');
});

// Outcomes (Sprint 15B): time on task, mastery, ladder health, readiness, coming back; groups only.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:manage-content'])->get('hq/outcomes', [OutcomeController::class, 'index'])->name('hq.outcomes.index');

// Pilots (Sprint 15C): batches, locked success criteria, baseline and endline checks, feedback.
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:manage-content'])->prefix('hq/pilots')->name('hq.pilots.')->controller(PilotController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::post('demo', 'demo')->name('demo');
    Route::get('{pilot}', 'show')->name('show');
    Route::get('{pilot}/report', 'report')->name('report');
    Route::get('{pilot}/report.pdf', 'pdf')->name('pdf');
    Route::put('{pilot}', 'update')->name('update');
    Route::post('{pilot}/start', 'start')->name('start');
    Route::post('{pilot}/end', 'end')->name('end');
});

// Sprint 28A: Content Studio — one organised place per subject (HQ and subject experts).
Route::middleware(['auth', 'verified', 'two-factor', 'audit', 'can:review-content'])->prefix('studio')->name('studio.')->controller(StudioController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('chapters/{unit}', 'chapter')->name('chapter');
    Route::put('chapters/{unit}/class', 'setClass')->name('chapter.class');
    Route::post('chapters/{unit}/run', 'run')->middleware(['feature:content_ai', 'throttle:10,1'])->name('chapter.run'); // Sprint 28C
    Route::post('chapters/{unit}/publish', 'publish')->middleware('throttle:10,1')->name('chapter.publish');
    Route::get('topics/{topic}', 'topic')->name('topic');
    // Sprint 28D: mind maps, Kannada copies and the print views.
    Route::post('topics/{topic}/mind-map', 'makeMindMap')->middleware('throttle:30,1')->name('mind-map');
    Route::post('topics/{topic}/kannada', 'kannada')->middleware(['feature:content_ai', 'throttle:10,1'])->name('kannada');
    Route::get('topics/{topic}/print', 'printTopic')->name('print');
    Route::get('chapters/{unit}/{kind}', 'printChapter')->whereIn('kind', ['booklet', 'cheat-sheet'])->name('chapter.print');
    // Sprint 28B: feedback, redrafts, history and "My work".
    Route::controller(StudioWorkController::class)->group(function () {
        Route::get('my-work', 'myWork')->name('my-work');
        Route::post('topics/{topic}/feedback', 'storeFeedback')->middleware('throttle:60,1')->name('feedback.store');
        Route::put('feedback/{feedback}', 'closeFeedback')->name('feedback.close');
        Route::post('topics/{topic}/redraft', 'redraft')->middleware(['feature:content_ai', 'throttle:10,1'])->name('redraft');
        Route::post('topics/{topic}/up-to-date', 'upToDate')->name('up-to-date');
        Route::get('redrafts/{redraft}', 'showRedraft')->name('redrafts.show');
        Route::post('redrafts/{redraft}', 'decideRedraft')->name('redrafts.decide');
        Route::post('versions/{version}/revert', 'revert')->name('versions.revert');
    });
    Route::get('{subject}', 'subject')->where('subject', '[a-z0-9-]+')->name('subject');
});
