<?php

namespace Tests\Feature\Content;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentCheck;
use App\Models\ContentItem;
use App\Models\ItemStat;
use App\Models\LessonProgress;
use App\Models\LessonQuality;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\TopicGroup;
use App\Models\User;
use App\Services\Billing\Access;
use App\Services\Content\ItemAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

class ItemAnalyticsTest extends TestCase
{
    use BuildsCollege, RefreshDatabase;

    /** @var list<Student> */
    private array $strong = [];

    /** @var list<Student> */
    private array $weak = [];

    private array $sessions = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        for ($i = 0; $i < 20; $i++) {
            $this->strong[] = $this->student(sprintf('+91981%07d', $i), "Strong {$i}");
            $this->weak[] = $this->student(sprintf('+91982%07d', $i), "Weak {$i}");
        }
        // Filler answers give every student an overall share right: strong 90%, weak 30%.
        $filler = $this->questions('Physics')->take(10)->values();
        foreach ([$this->strong, $this->weak] as $g => $group) {
            foreach ($group as $i => $s) {
                foreach ($filler as $j => $q) {
                    $this->answer($s, $q, $g === 0 ? $j !== $i % 10 : $j < 3);
                }
            }
        }
    }

    private function questions(string $subject)
    {
        return Question::query()->whereHas('topic', fn ($t) => $t->where('unit_id', $this->units[$subject]->id))->orderBy('id')->get();
    }

    private function answer(Student $s, Question $q, bool $right, ?string $choice = null): void
    {
        $unit = $q->topic()->value('unit_id');
        $session = $this->sessions["{$s->id}|{$unit}"] ??= PracticeSession::create(['student_id' => $s->id, 'unit_id' => $unit, 'kind' => 'practice', 'size' => 50, 'level' => 2, 'status' => 'active'])->id;
        PracticeAttempt::create(['practice_session_id' => $session, 'student_id' => $s->id, 'unit_id' => $unit, 'question_id' => $q->id, 'level' => $q->level,
            'answer' => [$choice ?? ($right ? 'A' : 'B')], 'correct' => $right, 'seconds' => 40]);
    }

    public function test_questions_are_measured_relevelled_and_held(): void
    {
        $confusing = $this->questions('Chemistry')->first();
        $tooHard = $this->questions('Biology')->firstWhere('level', 2);
        $farOff = $this->questions('Biology')->firstWhere('level', 5);
        foreach ($this->strong as $i => $s) {
            $this->answer($s, $confusing, false);   // stronger students pick B
            $this->answer($s, $tooHard, true);
            $this->answer($s, $farOff, true);
        }
        foreach ($this->weak as $i => $s) {
            $this->answer($s, $confusing, true);
            $this->answer($s, $tooHard, $i < 3);     // 23 of 40 right: plays like level 3
            $this->answer($s, $farOff, true);        // everyone right: plays like level 1
        }
        // An expert learner's answers never count.
        $expert = $this->student('+919830000000', 'Expert');
        $expert->forceFill(['expert_reviewer' => true])->save();
        $this->answer($expert, $confusing, true);

        $r = app(ItemAnalytics::class)->run();
        $this->assertGreaterThanOrEqual(1, $r['held']);

        $c = ItemStat::query()->where('question_id', $confusing->id)->sole();
        $this->assertSame([40, 0.5, -1.0], [$c->answers, $c->p_right, $c->discrimination]);
        $this->assertEqualsCanonicalizing(['confusing', 'key_doubt'], array_values(array_diff($c->flags, ['relevel_review'])));
        $this->assertSame(['A' => 0.5, 'B' => 0.5], $c->options);
        $this->assertSame([ReviewStatus::InReview, true], [$confusing->fresh()->status, $confusing->fresh()->flagged]);

        $this->assertSame([3, 2], [$tooHard->fresh()->level, $tooHard->fresh()->level_before]);
        $this->assertSame(5, $farOff->fresh()->level); // four levels off: HQ decides
        $this->assertContains('relevel_review', ItemStat::query()->where('question_id', $farOff->id)->value('flags'));
        $this->assertSame(1, ItemStat::query()->where('question_id', $farOff->id)->value('suggested_level'));
    }

    public function test_expert_approved_questions_are_flagged_but_not_moved_or_hidden(): void
    {
        $q = $this->questions('Chemistry')->first();
        $q->decisions()->create(['user_id' => User::factory()->hqAdmin()->create()->id, 'decision' => 'approved', 'version' => 1]);
        foreach ($this->strong as $s) {
            $this->answer($s, $q, false);
        }
        foreach ($this->weak as $s) {
            $this->answer($s, $q, true);
        }
        app(ItemAnalytics::class)->run();
        $this->assertSame([ReviewStatus::Approved, false], [$q->fresh()->status, (bool) $q->fresh()->flagged]);
        $this->assertContains('confusing', ItemStat::query()->where('question_id', $q->id)->value('flags'));
    }

    public function test_lesson_quality_scores_need_ten_learners(): void
    {
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Thin lens']);
        $lesson = ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['scenes' => []]]);
        foreach (array_slice($this->strong, 0, 12) as $i => $s) {
            LessonProgress::create(['student_id' => $s->id, 'content_item_id' => $lesson->id, 'scene_index' => 3, 'seconds' => 300,
                'try_right' => $i < 4 ? 1 : 0, 'try_wrong' => $i < 4 ? 0 : 1, 'completed_at' => $i < 4 ? now() : null]);
        }
        app(ItemAnalytics::class)->lessons();
        $l = LessonQuality::query()->sole();
        $this->assertSame([12, 0.333, 0.333], [$l->learners, $l->completion, $l->checkpoint_right]);
        $this->assertSame(47, $l->score); // 100 × (0.4 × ⅓ + 0.4 × ⅓ + 0.2)
        $this->assertCount(2, $l->notes);
    }

    public function test_hq_page_rules_restore_and_expert_learners(): void
    {
        $q = $this->questions('Biology')->firstWhere('level', 2);
        foreach ($this->strong as $s) {
            $this->answer($s, $q, true);
        }
        foreach ($this->weak as $i => $s) {
            $this->answer($s, $q, $i < 3);
        }
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post('/hq/items/run')->assertRedirect();
        $this->get('/hq/items')->assertOk()->assertInertia(fn ($p) => $p->component('hq/items/index')->where('summary.relevelled', $this->summaryRelevelled()));
        $this->post("/hq/items/{$q->id}/restore")->assertRedirect();
        $this->assertSame([2, null], [$q->fresh()->level, $q->fresh()->level_before]);
        $this->post('/hq/items/rules', ['min_answers' => 5, 'auto_relevel' => false, 'window_days' => 90])->assertSessionHasErrors('min_answers');
        $this->post('/hq/items/rules', ['min_answers' => 50, 'auto_relevel' => false, 'window_days' => 90])->assertRedirect();
        $this->assertSame(0, app(ItemAnalytics::class)->rules()['auto_relevel']);

        $this->post('/hq/items/experts', ['phone' => '9845012345', 'name' => 'Dr Rao'])->assertRedirect();
        $expert = Student::query()->where('expert_reviewer', true)->sole();
        $this->assertTrue(app(Access::class)->allowed($expert));
        $this->actingAs($this->lecturer)->get('/hq/items')->assertForbidden();

        // In the app: "Looks right" for experts only; an expert's report hides the item at once.
        $expert->forceFill(['consent_state' => 'granted'])->save();
        Sanctum::actingAs($expert, ['study']);
        $this->getJson('/api/v1/me')->assertJsonPath('student.expert', true);
        $this->postJson('/api/v1/checks', ['kind' => 'question', 'id' => $q->id])->assertOk();
        $this->assertSame(1, ContentCheck::query()->count());
        $this->postJson('/api/v1/reports', ['kind' => 'question', 'id' => $q->id, 'reason' => 'wrong_answer'])->assertOk();
        $this->assertTrue((bool) $q->fresh()->paused);
        $this->actingAs($admin)->get('/hq/reports')->assertInertia(fn ($p) => $p->where('items.0.expert', true));

        Sanctum::actingAs($this->strong[0], ['study']);
        $this->postJson('/api/v1/checks', ['kind' => 'question', 'id' => $q->id])->assertForbidden();
        $this->actingAs($admin)->delete("/hq/items/experts/{$expert->id}")->assertRedirect();
        $this->assertFalse($expert->fresh()->expert_reviewer);
    }

    private function summaryRelevelled(): int
    {
        return Question::query()->whereNotNull('level_before')->count();
    }
}
