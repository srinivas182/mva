<?php

namespace Tests\Feature\Learning;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Mistake;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\Tip;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use App\Services\Learning\Tips;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoChaptersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 19C: revision packs, part tests, the night tip's recap link, and the demo chapters. */
class RevisionTest extends TestCase
{
    use BuildsCollege, RefreshDatabase;

    private Student $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->ravi = $this->student('+919800000011', 'Ravi');
        Sanctum::actingAs($this->ravi, ['study']);
    }

    public function test_revision_pack_groups_the_part_and_the_part_test_spans_its_chapters(): void
    {
        $physics = $this->units['Physics'];
        $physics->update(['section' => 'Optics']);
        $second = Unit::create(['subject_id' => $physics->subject_id, 'label' => 'Unit 2', 'title' => 'Physics 2', 'section' => 'Optics', 'position' => 2]);
        Unit::create(['subject_id' => $physics->subject_id, 'label' => 'Unit 3', 'title' => 'Mechanics 1', 'section' => 'Mechanics', 'position' => 3]);
        $topic = Topic::create(['unit_id' => $second->id, 'title' => 'Physics 2 topic', 'position' => 1]);
        foreach (range(1, 15) as $i) {
            Question::create(['topic_id' => $topic->id, 'level' => ($i % 5) + 1, 'answer_type' => 'single', 'stem' => "P2 Q{$i}", 'options' => [['label' => 'A', 'text' => 'x', 'is_correct' => true], ['label' => 'B', 'text' => 'y', 'is_correct' => false]],
                'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'estimated_seconds' => 60, 'status' => ReviewStatus::Approved]);
        }
        $q = Question::query()->where('topic_id', $topic->id)->first();
        Mistake::create(['student_id' => $this->ravi->id, 'question_id' => $q->id, 'unit_id' => $second->id, 'status' => 'open', 'stage' => 0, 'due_on' => now()->toDateString()]);

        $pack = $this->getJson("/api/v1/units/{$physics->id}/revision")->assertOk()->json();
        $this->assertSame('Physics · Optics', $pack['title']);
        $this->assertSame(['Physics 1', 'Physics 2'], array_column($pack['chapters'], 'title'));
        $this->assertSame(1, $pack['notebook']);

        $paper = $this->postJson('/api/v1/tests', ['kind' => 'part', 'unit_id' => $second->id])->assertOk()->json('test');
        $attempt = TestAttempt::findOrFail($paper['id']);
        $ids = collect($attempt->paper['sections'])->flatMap(fn ($s) => $s['question_ids']);
        $this->assertCount(30, $ids);
        $units = Question::query()->whereIn('questions.id', $ids)->join('topics', 'topics.id', '=', 'questions.topic_id')->distinct()->pluck('topics.unit_id')->sort()->values()->all();
        $this->assertSame([$physics->id, $second->id], $units);
        $this->assertSame($attempt->id, $this->postJson('/api/v1/tests', ['kind' => 'part', 'unit_id' => $physics->id])->json('test.id')); // same part: resumes
    }

    public function test_night_tip_links_the_days_biggest_miss_to_its_recap_and_traps_chunks(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 20:00', 'Asia/Kolkata'));
        $unit = $this->units['Physics'];
        $topic = $unit->topics()->first();
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'T']);
        $make = fn (string $chunk) => ContentItem::create(['topic_group_id' => $group->id, 'topic_id' => $topic->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['chunk' => $chunk, 'title' => $chunk, 'scenes' => [['order' => 1, 'narration' => 'x']]]]);
        $recap = $make('recap');
        $traps = $make('traps');
        $s = PracticeSession::create(['student_id' => $this->ravi->id, 'unit_id' => $unit->id, 'kind' => 'practice', 'size' => 15, 'level' => 2, 'status' => 'active']);
        foreach (Question::query()->where('topic_id', $topic->id)->limit(3)->get() as $q) {
            PracticeAttempt::create(['practice_session_id' => $s->id, 'student_id' => $this->ravi->id, 'unit_id' => $unit->id, 'question_id' => $q->id, 'level' => 1, 'correct' => false]);
        }
        app(Tips::class)->build($this->ravi, 'night', CarbonImmutable::parse('2026-12-14', 'Asia/Kolkata'));
        $tip = Tip::query()->where('student_id', $this->ravi->id)->where('slot', 'night')->sole();
        $this->assertSame([$recap->id, $traps->id], [$tip->data['recap_lesson_id'], $tip->data['traps_lesson_id']]);
        $this->assertStringContainsString($topic->title, implode(' ', $tip->lines));
    }

    public function test_demo_chapters_seed_chemistry_and_biology_packs(): void
    {
        $chem = Unit::query()->whereHas('subject', fn ($s) => $s->where('name', 'Chemistry'))->first();
        $chem->update(['title' => 'Some basic concepts of chemistry']);
        $bio = Unit::query()->whereHas('subject', fn ($s) => $s->where('name', 'Biology'))->first();
        $bio->update(['title' => 'Cell: the unit of life']);
        (new DemoChaptersSeeder)->run();
        $this->assertSame(12, Question::query()->where('source', 'demo')->whereHas('topic', fn ($t) => $t->where('unit_id', $chem->id))->count());
        $this->assertSame(24, Question::query()->where('source', 'demo')->whereHas('topic', fn ($t) => $t->where('unit_id', $bio->id))->count());
        foreach (Question::query()->where('source', 'demo')->get() as $q) {
            $this->assertSame(1, collect($q->options)->where('is_correct', true)->count());
            $this->assertSame(['A', 'B', 'C', 'D'], array_column($q->options, 'label'));
        }
        $topic = Topic::query()->where('title', 'Mole concept and molar mass')->sole();
        $this->getJson("/api/v1/topics/{$topic->id}/pack")->assertOk()->assertJsonPath('sample', true)->assertJsonPath('formulas.items.0', 'n = mass / molar mass');
    }
}
