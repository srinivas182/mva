<?php

namespace Tests\Feature;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\GateReview;
use App\Models\LessonScene;
use App\Models\LessonVideo;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use App\Models\User;
use App\Services\Gate\GateOne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GateOneTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Unit $unit;

    private Topic $ready;

    private Topic $partial;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->hqAdmin()->create();
        $exam = Exam::create(['code' => 'NEET', 'name' => 'NEET UG']);
        $subject = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $this->unit = Unit::create(['subject_id' => $subject->id, 'label' => 'Unit 9', 'title' => 'Optics', 'position' => 9]);
        $this->ready = $this->topic('Thin lens formula', complete: true);
        $this->partial = $this->topic('Total internal reflection', complete: false);
        AppSetting::put('gate1.questions_per_level', 2);
    }

    private function topic(string $title, bool $complete): Topic
    {
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => $title]);
        $topic = Topic::create(['unit_id' => $this->unit->id, 'topic_group_id' => $group->id, 'title' => $title, 'position' => 1]);
        $script = null;
        foreach (GateOne::PACK as $type) {
            $item = ContentItem::create([
                'topic_group_id' => $group->id, 'topic_id' => $topic->id, 'type' => $type,
                'status' => $complete || $type !== ContentType::Flashcards ? ReviewStatus::Approved : ReviewStatus::InReview,
                'body' => $type === ContentType::LessonScript ? ['scenes' => [['narration' => 'a'], ['narration' => 'b']]] : ['x' => 1],
            ]);
            if ($type === ContentType::LessonScript) {
                $script = $item;
            }
        }
        foreach ([0, 1] as $i) {
            LessonScene::create(['content_item_id' => $script->id, 'scene_index' => $i, 'status' => $complete || $i === 0 ? 'approved' : 'draft', 'duration' => 6, 'doc' => ['objects' => []]]);
        }
        LessonVideo::create([
            'content_item_id' => $script->id, 'kind' => 'lesson', 'title' => $title, 'status' => $complete ? 'approved' : 'ready', 'version' => 1,
            'output' => ['duration' => 300], 'costs' => ['totals' => ['tts_characters' => 500000, 'avatar_seconds' => 60, 'render_seconds' => 1800]],
        ]);
        if ($complete) {
            LessonVideo::create(['content_item_id' => $script->id, 'kind' => 'trap', 'trap_index' => 0, 'title' => 'Trap', 'status' => 'ready', 'version' => 1]);
        }
        foreach (range(1, 7) as $level) {
            $count = ! $complete && $level === 5 ? 0 : 2;
            for ($n = 1; $n <= $count; $n++) {
                Question::create([
                    'topic_id' => $topic->id, 'level' => $level, 'answer_type' => 'single', 'stem' => "Q{$level}-{$n} {$title}", 'options' => ['a', 'b', 'c', 'd'],
                    'status' => ReviewStatus::Approved, 'fingerprint' => md5("{$title}{$level}{$n}"), 'version' => 1,
                ]);
            }
        }

        return $topic;
    }

    public function test_hq_chooses_pilot_chapters_and_sees_what_is_missing(): void
    {
        $this->actingAs($this->admin)->post('/gate/units', ['unit_ids' => [$this->unit->id], 'target' => 2])->assertSessionHasNoErrors();
        $this->assertSame([$this->unit->id], app(GateOne::class)->unitIds());

        $chapter = app(GateOne::class)->chapter($this->unit);
        $rows = collect($chapter['topics'])->keyBy('title');
        $this->assertTrue($rows['Thin lens formula']['complete']);
        $partial = $rows['Total internal reflection'];
        $this->assertFalse($partial['complete']);
        $this->assertSame(['pack' => false, 'scenes' => false, 'video' => false, 'traps' => false, 'questions' => false], $partial['checks']);
        $this->assertSame(0, $partial['levels'][5]);
        $this->assertSame('in_review', collect($partial['pack'])->firstWhere('type', 'flashcards')['status']);

        $this->assertSame(1, $chapter['summary']['complete']);
        $this->assertSame(10.0, $chapter['summary']['minutes']);
        $this->assertNull($chapter['summary']['cost_per_lesson'], 'no rates yet');

        $this->actingAs($this->admin)->post('/gate/rates', ['voice_per_million_chars' => 1300, 'presenter_per_minute' => 100, 'render_per_hour' => 20])->assertSessionHasNoErrors();
        $summary = app(GateOne::class)->chapter($this->unit)['summary'];
        // Per topic: 0.5M chars × 1300 + 1 min × 100 + 0.5 h × 20 = 760; two topics.
        $this->assertSame(1520, $summary['cost_rupees']);
        $this->assertSame(760, $summary['cost_per_lesson']);

        $this->actingAs($this->admin)->get('/gate')->assertOk()->assertInertia(fn ($p) => $p->component('gate/index')->has('chapters', 1)->where('manage', true));
    }

    public function test_judges_score_and_hq_decides(): void
    {
        $expert = User::factory()->expert(['Physics'])->create();
        $scores = ['clarity' => 5, 'visuals' => 4, 'accuracy' => 5, 'playback' => 3, 'cost' => 4];

        $this->actingAs($expert)->post("/gate/units/{$this->unit->id}/score", ['scores' => $scores, 'verdict' => 'go'])->assertSessionHasErrors('unit');
        app(GateOne::class)->setUnits([$this->unit->id]);

        $this->actingAs($this->admin)->post('/gate/decision', ['verdict' => 'go'])->assertSessionHasErrors('verdict');
        $this->actingAs($expert)->post("/gate/units/{$this->unit->id}/score", ['scores' => $scores, 'verdict' => 'fix'])->assertSessionHasErrors('comment');
        $this->actingAs($expert)->post("/gate/units/{$this->unit->id}/score", ['scores' => array_merge($scores, ['playback' => 7]), 'verdict' => 'go'])->assertSessionHasErrors('scores.playback');
        $this->actingAs($expert)->post("/gate/units/{$this->unit->id}/score", ['scores' => $scores, 'verdict' => 'fix', 'comment' => 'TIR lesson needs approved scenes'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/gate/units/{$this->unit->id}/score", ['scores' => array_merge($scores, ['playback' => 5]), 'verdict' => 'go'])->assertSessionHasNoErrors();
        // Scoring again updates the judge's card.
        $this->actingAs($expert)->post("/gate/units/{$this->unit->id}/score", ['scores' => $scores, 'verdict' => 'go', 'comment' => 'Fixed'])->assertSessionHasNoErrors();
        $this->assertSame(2, GateReview::count());

        $reviews = app(GateOne::class)->reviews($this->unit);
        $this->assertSame(['go' => 2, 'fix' => 0], ['go' => $reviews['go'], 'fix' => $reviews['fix']]);
        $this->assertSame(4.0, $reviews['averages']['playback']);

        $this->actingAs($expert)->get('/gate')->assertOk()->assertInertia(fn ($p) => $p->where('manage', false)->where('choices', []));
        $this->actingAs($expert)->post('/gate/decision', ['verdict' => 'go'])->assertForbidden();
        $this->actingAs($expert)->post('/gate/units', ['unit_ids' => [$this->unit->id], 'target' => 5])->assertForbidden();
        $this->actingAs($this->admin)->post('/gate/decision', ['verdict' => 'go', 'note' => 'Start Sprint 3'])->assertSessionHasNoErrors();
        $this->assertSame('go', AppSetting::get('gate1.decision')['verdict']);
    }
}
