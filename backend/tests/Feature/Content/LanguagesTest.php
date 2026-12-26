<?php

namespace Tests\Feature\Content;

use App\Enums\ReviewStatus;
use App\Models\AppTranslation;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use App\Services\Languages\Translator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

/** Sprint 24D: HQ adds a language, AI drafts what is missing, HQ edits and publishes. */
class LanguagesTest extends TestCase
{
    use FakesAiMedia;
    use RefreshDatabase;

    public function test_hq_adds_telugu_drafts_words_and_questions_edits_and_publishes(): void
    {
        $this->fakeAiMedia();
        $hq = User::factory()->hqAdmin()->create();
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $subject = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $unit = Unit::create(['subject_id' => $subject->id, 'label' => 'Unit 1', 'title' => 'Optics', 'position' => 1]);
        $topic = Topic::create(['unit_id' => $unit->id, 'title' => 'Lenses', 'position' => 1]);
        $opts = collect(['A', 'B'])->map(fn ($l) => ['label' => $l, 'text' => "Option {$l}", 'is_correct' => $l === 'A', 'why_tempting' => 'x'])->all();
        $q = Question::create(['topic_id' => $topic->id, 'level' => 3, 'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'status' => ReviewStatus::Approved,
            'answer_type' => 'single', 'stem' => 'A convex lens…', 'options' => $opts]);
        $lost = Question::create(['topic_id' => $topic->id, 'level' => 3, 'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'status' => ReviewStatus::Approved,
            'answer_type' => 'single', 'stem' => 'LOSE f = 20 cm', 'options' => $opts]);

        $this->actingAs($hq)->post('/hq/languages', ['code' => 'te', 'name' => 'తెలుగు'])->assertRedirect('/hq/languages?lang=te');
        $this->actingAs($hq)->post('/hq/languages', ['code' => 'kn', 'name' => 'Kannada'])->assertStatus(422); // built in
        $this->getJson('/api/v1/languages')->assertJsonCount(2, 'languages'); // not published yet

        $page = $this->actingAs($hq)->get('/hq/languages?lang=te')->assertOk();
        $te = collect($page->viewData('page')['props']['languages'])->firstWhere('code', 'te');
        $this->assertSame(0, $te['coverage']['ui'][0]);
        $this->assertGreaterThan(1000, $te['coverage']['ui'][1]);

        // Drafting runs as a queued job (synchronous in tests).
        $this->actingAs($hq)->post('/hq/languages/te/translate', ['part' => 'questions'])->assertSessionHasNoErrors();
        $this->assertSame('[te] A convex lens…', $q->fresh()->translations['te']['stem']);
        $this->assertSame('[te] Option B', $q->fresh()->translations['te']['options']['B']);
        $this->assertNull($lost->fresh()->translations); // a line that lost its numbers stays English

        app(Translator::class)->fillUi('te', 80);
        $this->assertSame(80, AppTranslation::query()->where('language', 'te')->count());
        $first = AppTranslation::query()->where('language', 'te')->orderBy('id')->first();
        $this->assertSame('[te] '.Translator::english()[$first->key], $first->text);
        $this->assertSame('ai', $first->source);

        // HQ's edit wins and is marked HQ; an unknown key is refused.
        $this->actingAs($hq)->post('/hq/languages/te/word', ['key' => 'tabs.today', 'text' => 'ఈరోజు'])->assertSessionHasNoErrors();
        $this->assertSame(['text' => 'ఈరోజు', 'source' => 'hq'], AppTranslation::query()->where('key', 'tabs.today')->first()->only(['text', 'source']));
        $this->actingAs($hq)->post('/hq/languages/te/word', ['key' => 'no.such.key', 'text' => 'x'])->assertNotFound();

        $this->actingAs($hq)->post('/hq/languages/te/publish', ['published' => true])->assertSessionHasNoErrors();
        $this->getJson('/api/v1/languages')->assertJsonPath('languages.2.code', 'te');
        $this->assertSame('ఈరోజు', $this->getJson('/api/v1/languages/te')->assertOk()->json('strings')['tabs.today']);
        $this->getJson('/api/v1/languages/ta')->assertNotFound();

        // Kannada gaps: the words the app ships are not drafted again.
        $missing = app(Translator::class)->missingUi('kn');
        $this->assertArrayNotHasKey('tabs.today', $missing);
        $this->assertArrayHasKey('app.name', $missing);
    }
}
