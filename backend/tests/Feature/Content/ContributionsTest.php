<?php

namespace Tests\Feature\Content;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Contribution;
use App\Models\ContributionItem;
use App\Models\Exam;
use App\Models\PastPaper;
use App\Models\Pattern;
use App\Models\Question;
use App\Models\User;
use App\Services\Content\Publishing;
use App\Services\Contributions\Contributing;
use App\Services\Learning\Practice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsCurriculum;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

/** Sprint 13: contributor uploads, the quality report, HQ approval and automatic production. */
class ContributionsTest extends TestCase
{
    use BuildsCurriculum, FakesAiMedia, RefreshDatabase;

    private Exam $exam;

    private User $expert;

    private User $hq;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->fakeAiMedia();
        $this->exam = $this->examWithCurriculum();
        $this->expert = User::factory()->expert(['Physics'])->create(['name' => 'Ravi Kumar']);
        $this->hq = User::factory()->hqAdmin()->create();
    }

    private function lensTopic()
    {
        return $this->topicTitled($this->exam, 'Thin lens');
    }

    private function uploadSheet(): Contribution
    {
        $this->actingAs($this->expert)->post('/contribute', [
            'kind' => 'questions', 'title' => 'Lens sheet', 'text' => "1. sheet text\nAnswer: A", 'unit_id' => $this->lensTopic()->unit_id,
        ])->assertRedirect();

        return Contribution::query()->latest('id')->firstOrFail();
    }

    public function test_a_sheet_is_split_into_items_the_contributor_checks_before_sending(): void
    {
        $c = $this->uploadSheet();
        $this->assertSame('ready', $c->status);
        [$one, $two] = $c->items()->get()->all();
        $this->assertSame($this->lensTopic()->id, $one->topic_id); // tagged by the AI
        $this->assertSame(3, $one->level);
        $this->assertTrue($two->payload['has_figure']);
        $this->assertFalse(collect($two->payload['options'])->contains('is_correct', true)); // never invented

        $this->get("/contribute/{$c->id}")->assertOk()->assertInertia(fn ($p) => $p->component('contribute/show')
            ->has('items', 2)->where('items.1.problems.0', 'Mark the correct option.'));

        // Cannot send until every item is complete, and only as the contributor's own work.
        $this->post("/contribute/{$c->id}/submit", ['declared_own' => true])->assertSessionHasErrors('submit');
        $this->post("/contribute/items/{$two->id}/remove")->assertRedirect();
        $this->post("/contribute/{$c->id}/submit")->assertSessionHasErrors('declared_own');

        // Another contributor cannot see or change it.
        $other = User::factory()->expert(['Physics'])->create();
        $this->actingAs($other)->get("/contribute/{$c->id}")->assertForbidden();
        $this->post("/contribute/items/{$one->id}", ['level' => 2])->assertForbidden();
    }

    public function test_quality_report_then_hq_approval_produces_a_live_question_with_credit(): void
    {
        AppSetting::put('contrib.settings', ['honorarium_question' => 50]);
        $c = $this->uploadSheet();
        $c->items()->where('position', 2)->delete();
        $this->post("/contribute/{$c->id}/submit", ['declared_own' => true])->assertSessionHasNoErrors();

        $item = $c->items()->sole();
        $this->assertSame('in_review', $item->status); // a new contributor's items always wait for HQ
        $this->assertTrue($item->quality_passed);
        $this->assertContains('worked solution', $item->quality['added']);
        $q = $item->question;
        $this->assertSame(ReviewStatus::Contributed, $q->status);
        $this->assertSame(['1/v = 1/f + 1/u', 'v = 15 cm'], $q->solution_steps); // filled in by the report
        $this->assertSame('Use the lens formula.', $q->hints[0]); // the contributor's own hint kept
        $this->assertFalse(Publishing::isLive($q));

        // A Biology expert cannot decide a Physics item; the contributor cannot approve their own.
        $this->actingAs(User::factory()->expert(['Biology'])->create())->get("/hq/contributions/{$item->id}")->assertForbidden();
        $this->actingAs($this->hq)->get('/hq/contributions')->assertOk()->assertInertia(fn ($p) => $p->component('hq/contributions/index')
            ->has('items', 1)->where('items.0.passed', true));
        $this->get("/hq/contributions/{$item->id}")->assertOk();

        $this->post("/hq/contributions/{$item->id}", ['decision' => 'approve', 'edits' => ['level' => 4]])->assertRedirect('/hq/contributions');
        $item->refresh();
        $q->refresh();
        $this->assertSame(['approved', 50.0], [$item->status, (float) $item->honorarium]);
        $this->assertSame(ReviewStatus::Approved, $q->status);
        $this->assertSame([4, $this->expert->id], [$q->level, $q->contributor_id]);
        $this->assertTrue(Publishing::isLive($q));
        $this->assertNotNull($q->pattern_id); // the AI's suggested type, matched or created for the topic
        $this->assertSame('Lens formula numericals', Pattern::find($q->pattern_id)->name);

        // Students see the credit only when the contributor chooses it.
        $this->assertNull(Practice::feedback($q)['credit']);
        $this->actingAs($this->expert)->post('/contribute/me', ['credit_name' => 'Ravi Kumar, Tumakuru', 'public_credit' => true])->assertRedirect();
        Contributing::forgetCredits();
        $this->assertSame('Ravi Kumar, Tumakuru', Practice::feedback($q)['credit']);

        $this->actingAs($this->expert)->get('/contribute/me')->assertOk()->assertInertia(fn ($p) => $p->component('contribute/me')
            ->where('summary.approved', 1)->where('summary.honorarium_owed', 50)->has('questions', 1));

        $this->actingAs($this->hq)->post("/hq/contributions/contributors/{$this->expert->id}", ['action' => 'paid', 'reference' => 'UTR123'])->assertRedirect();
        $this->assertNotNull($item->fresh()->honorarium_paid_at);
    }

    public function test_trusted_contributors_go_live_at_once_and_sending_back_takes_it_off(): void
    {
        AppSetting::put('contrib.settings', ['trust_after' => 0]);
        $c = $this->uploadSheet();
        $c->items()->where('position', 2)->delete();
        $this->post("/contribute/{$c->id}/submit", ['declared_own' => true]);
        $item = $c->items()->sole();
        $this->assertSame('live', $item->status);
        $q = $item->question;
        $this->assertTrue(Publishing::isLive($q), json_encode([$q->status, $q->flagged, $q->paused, $q->checks]));

        $this->actingAs($this->hq)->post("/hq/contributions/{$item->id}", ['decision' => 'send_back'])->assertSessionHasErrors('note');
        $this->post("/hq/contributions/{$item->id}", ['decision' => 'send_back', 'note' => 'Say convex lens in option A.']);
        $item->refresh();
        $this->assertSame('changes_requested', $item->status);
        $this->assertFalse(Publishing::isLive($item->question));

        // The contributor fixes it and sends it again; it goes live again after the checks.
        $this->actingAs($this->expert)->post("/contribute/items/{$item->id}", ['payload' => array_merge($item->payload, ['stem' => $item->payload['stem'].' (convex lens)'])])->assertRedirect();
        $this->post("/contribute/{$c->id}/submit", ['declared_own' => true])->assertSessionHasNoErrors();
        $this->assertSame('live', $item->fresh()->status);
        $this->assertSame(1, Question::query()->where('source', 'contributor')->count()); // the same question, a new version
    }

    public function test_failed_checks_and_copied_material_never_go_live(): void
    {
        AppSetting::put('contrib.settings', ['trust_after' => 0]);
        $this->solveMatches = false;
        $c = $this->uploadSheet();
        $c->items()->where('position', 2)->delete();
        $this->post("/contribute/{$c->id}/submit", ['declared_own' => true]);
        $item = $c->items()->sole();
        $this->assertSame('in_review', $item->status);
        $this->assertFalse($item->quality_passed);
        $this->assertFalse($item->quality['checks']['independent_solve']['passed']);

        $this->solveMatches = true;
        $this->assessCopied = true;
        $c2 = $this->uploadSheet();
        $c2->items()->where('position', 2)->delete();
        $this->post("/contribute/{$c2->id}/submit", ['declared_own' => true]);
        $copied = $c2->items()->sole();
        $this->assertSame('changes_requested', $copied->status); // back to the contributor to confirm
        $this->assertStringContainsString('looks copied', $copied->hq_note);

        $this->post("/contribute/items/{$copied->id}", ['payload' => array_merge($copied->payload, ['own_confirmed' => true])]);
        $this->post("/contribute/{$c2->id}/submit", ['declared_own' => true]);
        $copied->refresh();
        $this->assertSame('in_review', $copied->status); // now HQ decides, even for a trusted contributor
        $this->assertTrue($copied->quality['copy']['confirmed_own']);
    }

    public function test_notes_add_traps_flashcards_and_notes_with_credit(): void
    {
        $topic = $this->lensTopic();
        $this->actingAs($this->expert)->post('/contribute', ['kind' => 'notes', 'title' => 'Lens notes', 'text' => 'notes', 'topic_id' => $topic->id]);
        $c = Contribution::query()->latest('id')->firstOrFail();
        $this->post("/contribute/{$c->id}/submit", ['declared_own' => true]);
        $item = $c->items()->sole();
        $this->assertSame(['in_review', 1], [$item->status, $item->quality['traps']]);

        $this->actingAs($this->hq)->post("/hq/contributions/{$item->id}", ['decision' => 'approve']);
        $traps = ContentItem::query()->where('topic_group_id', $topic->fresh()->topic_group_id)->where('type', ContentType::Traps)->sole();
        $this->assertSame(['Sign of u', 'Ravi Kumar'], [$traps->body['items'][0]['trap'], $traps->body['items'][0]['from']]);
        $cards = ContentItem::query()->where('topic_group_id', $topic->fresh()->topic_group_id)->where('type', ContentType::Flashcards)->sole();
        $this->assertSame('Dioptre', $cards->body['cards'][0]['back']);
    }

    public function test_past_paper_and_rules_and_pausing(): void
    {
        $this->actingAs($this->expert)->post('/contribute', [
            'kind' => 'past_paper', 'title' => 'NEET 2024', 'exam_id' => $this->exam->id, 'year' => 2024, 'session' => 'May',
            'file' => UploadedFile::fake()->create('paper.pdf', 50, 'application/pdf'),
        ])->assertRedirect();
        $c = Contribution::query()->latest('id')->firstOrFail();
        $this->post("/contribute/{$c->id}/submit", ['declared_own' => true]);
        $this->actingAs($this->hq)->post('/hq/contributions/'.$c->items()->sole()->id, ['decision' => 'approve'])->assertSessionHasNoErrors();
        $paper = PastPaper::query()->sole();
        $this->assertSame([2024, 'May', 'Contributed by Ravi Kumar'], [$paper->year, $paper->session, $paper->source]);

        // HQ rules: lecturers off, pausing a contributor.
        $this->post('/hq/contributions/settings', ['lecturers' => false, 'target_per_cell' => 2, 'trust_after' => 5, 'honorarium_question' => 0,
            'honorarium_note' => 0, 'honorarium_past_paper' => 0, 'honorarium_model' => 0, 'signals_min_answers' => 30])->assertSessionHasNoErrors();
        $this->assertSame(2, Contributing::settings()['target_per_cell']);
        $this->post("/hq/contributions/contributors/{$this->expert->id}", ['action' => 'pause', 'reason' => 'Too many copied items']);
        $this->actingAs($this->expert)->post('/contribute', ['kind' => 'questions', 'title' => 'x', 'text' => '1. a'])->assertSessionHasErrors('kind');

        // Students and partner staff cannot reach the portal.
        $this->actingAs(User::factory()->create())->get('/contribute')->assertForbidden();
    }

    public function test_wanted_board_lists_thin_question_types_and_uploads_for_a_cell_are_pre_tagged(): void
    {
        $topic = $this->lensTopic();
        $pattern = Pattern::create(['topic_id' => $topic->id, 'code' => 'lens', 'name' => 'Lens formula numericals', 'is_active' => true, 'past_frequency' => 4, 'seen_in_past_papers' => true]);
        $this->actingAs($this->expert)->get('/contribute')->assertOk()->assertInertia(fn ($p) => $p->component('contribute/index')
            ->where('wanted.0.type', 'Lens formula numericals')->where('wanted.0.needed', 3)->where('wanted.0.level', 1));

        // A Biology expert does not see Physics cells.
        $this->actingAs(User::factory()->expert(['Biology'])->create())->get('/contribute')->assertInertia(fn ($p) => $p->has('wanted', 0));

        $this->actingAs($this->expert)->post('/contribute', ['kind' => 'questions', 'title' => 'For L4', 'text' => 'x',
            'wanted' => ['topic_id' => $topic->id, 'pattern_id' => $pattern->id, 'level' => 4]]);
        $item = ContributionItem::query()->latest('id')->firstOrFail();
        $this->assertSame([$pattern->id, 4], [$item->pattern_id, $item->level]);
        $this->get('/contribute')->assertInertia(fn ($p) => $p->where('wanted', fn ($cells) => collect($cells)->firstWhere('level', 4)['in_progress'] === 2));
    }
}
