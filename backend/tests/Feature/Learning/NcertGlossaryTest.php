<?php

namespace Tests\Feature\Learning;

use App\Models\GlossaryTerm;
use App\Models\NcertRef;
use App\Models\PastPaper;
use App\Models\PastQuestion;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

/** Sprint 19D: NCERT references (page and lines only), "lines asked before" practice, English–Kannada glossary. */
class NcertGlossaryTest extends TestCase
{
    use BuildsCollege, FakesAiMedia, RefreshDatabase;

    private Student $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->fakeAiMedia();
        $this->ravi = $this->student('+919800000011', 'Ravi');
    }

    public function test_reviewer_sets_a_reference_and_ncert_line_practice_serves_lines_asked_before(): void
    {
        $unit = $this->units['Physics'];
        $topic = $unit->topics()->first();
        $questions = Question::query()->where('topic_id', $topic->id)->orderBy('id')->get();
        $admin = User::factory()->hqAdmin()->create();
        // Two questions on page 214 lines 8–14 (one on line 10, one on 12–20), one elsewhere.
        $this->actingAs($admin)->post("/review/questions/{$questions[0]->id}/ncert", ['book' => 'leph1', 'chapter' => 9, 'page' => 214, 'line_from' => 10, 'line_to' => 10])->assertSessionHasNoErrors();
        $this->post("/review/questions/{$questions[1]->id}/ncert", ['book' => 'leph1', 'chapter' => 9, 'page' => 214, 'line_from' => 12, 'line_to' => 20])->assertSessionHasNoErrors();
        $this->post("/review/questions/{$questions[2]->id}/ncert", ['book' => 'leph1', 'chapter' => 9, 'page' => 230, 'line_from' => 1, 'line_to' => 3])->assertSessionHasNoErrors();
        $this->post("/review/questions/{$questions[3]->id}/ncert", ['book' => 'nope', 'chapter' => 9, 'page' => 1, 'line_from' => 3, 'line_to' => 1])->assertSessionHasErrors(['book', 'line_to']);
        $this->assertSame('Class 12 Physics Part I, chapter 9, page 214, line 10', NcertRef::query()->where('linkable_id', $questions[0]->id)->sole()->label());

        Sanctum::actingAs($this->ravi, ['study']);
        $this->postJson('/api/v1/practice/sessions', ['kind' => 'ncert', 'unit_id' => $unit->id])->assertStatus(409)->assertJsonPath('code', 'ncert_not_ready');

        $paper = PastPaper::create(['exam_id' => $unit->subject->exam_id, 'year' => 2024, 'session' => 'main', 'source' => 'official', 'status' => 'ready', 'paper_path' => 'p.pdf']);
        $past = PastQuestion::create(['past_paper_id' => $paper->id, 'number' => 1, 'stem' => 'Past', 'topic_id' => $topic->id, 'fingerprint' => md5('past')]);
        NcertRef::create(['linkable_type' => PastQuestion::class, 'linkable_id' => $past->id, 'book' => 'leph1', 'chapter' => 9, 'page' => 214, 'line_from' => 8, 'line_to' => 14, 'status' => 'approved']);

        $state = $this->postJson('/api/v1/practice/sessions', ['kind' => 'ncert', 'unit_id' => $unit->id])->assertOk()->json();
        $session = PracticeSession::findOrFail($state['session']['id']);
        $this->assertEqualsCanonicalizing([$questions[0]->id, $questions[1]->id], $session->queue);
        $this->assertSame(1, $this->getJson("/api/v1/units/{$unit->id}/pack")->json('ncert.lines_asked'));

        // Feedback points to the page and lines, never the text.
        $q = Question::find($state['next']['question']['id']);
        $r = $this->postJson("/api/v1/practice/sessions/{$session->id}/answers", ['question_id' => $q->id, 'answer' => 'B'])->assertOk()->json('result');
        $this->assertStringStartsWith('Class 12 Physics Part I, chapter 9, page 214', $r['ncert']['label']);
    }

    public function test_glossary_is_drafted_by_ai_approved_by_an_expert_and_only_approved_terms_reach_students(): void
    {
        $unit = $this->units['Physics'];
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post("/hq/glossary/units/{$unit->id}/draft")->assertSessionHasNoErrors();
        $term = GlossaryTerm::query()->sole();
        $this->assertSame(['draft', 'ನಾಭಿ ದೂರ'], [$term->status, $term->term_kn]);
        $this->get("/hq/glossary?unit={$unit->id}")->assertOk()->assertInertia(fn ($p) => $p->component('hq/glossary/index')->has('terms', 1));

        Sanctum::actingAs($this->ravi, ['study']);
        $this->getJson("/api/v1/glossary?unit_id={$unit->id}")->assertOk()->assertJsonCount(0, 'terms');

        $this->actingAs($admin)->put("/hq/glossary/{$term->id}", ['term_en' => 'Focal length', 'term_kn' => 'ನಾಭಿ ದೂರ', 'meaning_en' => 'Distance from the optical centre to the focus.', 'meaning_kn' => 'ದೃಕ್ ಕೇಂದ್ರದಿಂದ ನಾಭಿಯವರೆಗಿನ ದೂರ.', 'example' => 'f = 10 cm', 'approve' => true])->assertSessionHasNoErrors();
        Sanctum::actingAs($this->ravi, ['study']);
        $this->getJson("/api/v1/glossary?unit_id={$unit->id}")->assertJsonPath('terms.0.meaning_en', 'Distance from the optical centre to the focus.');
        $this->getJson('/api/v1/glossary?q=ನಾಭಿ')->assertJsonCount(1, 'terms');
        // Sprint 24B: the compact list behind tap-any-term carries the approved word, fresh after approval.
        $this->getJson('/api/v1/glossary/terms')->assertOk()->assertJsonPath('terms.0.term_kn', 'ನಾಭಿ ದೂರ')->assertJsonCount(1, 'terms');
        $this->assertSame(1, $this->getJson("/api/v1/units/{$unit->id}/pack")->json('glossary'));
        // Drafting again skips terms already there.
        $this->actingAs($admin)->post("/hq/glossary/units/{$unit->id}/draft");
        $this->assertSame(1, GlossaryTerm::query()->count());
    }
}
