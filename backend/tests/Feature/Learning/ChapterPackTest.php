<?php

namespace Tests\Feature\Learning;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\PastPaper;
use App\Models\PastQuestion;
use App\Models\Pattern;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

/** Sprint 19B: cheat sheet from the topic packs, concept map in the student's colours, past-paper analysis. */
class ChapterPackTest extends TestCase
{
    use BuildsCollege, FakesAiMedia, RefreshDatabase;

    private Student $ravi;

    private Topic $lens;

    private Topic $mirror;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->fakeAiMedia();
        $this->ravi = $this->student('+919800000011', 'Ravi');
        Sanctum::actingAs($this->ravi, ['study']);
        $unit = $this->units['Physics'];
        $this->lens = $unit->topics()->first();
        $this->mirror = Topic::create(['unit_id' => $unit->id, 'title' => 'Mirrors', 'position' => 2]);
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Lenses']);
        $this->lens->update(['topic_group_id' => $group->id]);
        $add = fn (ContentType $t, array $body) => ContentItem::create(['topic_group_id' => $group->id, 'topic_id' => $this->lens->id, 'type' => $t, 'status' => ReviewStatus::Approved, 'body' => $body]);
        $add(ContentType::KeyFormulas, ['items' => ['1/v - 1/u = 1/f', 'm = v/u']]);
        $add(ContentType::Traps, ['items' => [['trap' => 'Sign of u', 'how_to_avoid' => 'measure from the lens']]]);
        $add(ContentType::ExaminerCard, ['what_gets_asked' => ['Image position'], 'common_traps' => [], 'time_savers' => []]);
        $add(ContentType::Tips, ['items' => ['Draw the rays first']]);
    }

    public function test_cheat_sheet_compiles_the_topic_packs_and_downloads_as_a_branded_pdf(): void
    {
        $pack = $this->getJson("/api/v1/units/{$this->lens->unit_id}/pack")->assertOk()->json();
        $this->assertTrue($pack['cheat_sheet']['ready']);
        $this->assertSame([['topic' => $this->lens->title, 'formulas' => ['1/v - 1/u = 1/f', 'm = v/u'], 'asked' => 'Image position', 'tip' => 'Draw the rays first', 'trap' => 'Sign of u: measure from the lens']], $pack['cheat_sheet']['sections']);
        $this->get($pack['cheat_sheet']['pdf_url'])->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_concept_map_colours_topics_by_the_students_own_answers_and_keeps_only_valid_links(): void
    {
        $unit = $this->lens->unit_id;
        $s = PracticeSession::create(['student_id' => $this->ravi->id, 'unit_id' => $unit, 'kind' => 'practice', 'size' => 15, 'level' => 2, 'status' => 'active']);
        foreach (Question::query()->where('topic_id', $this->lens->id)->limit(6)->get() as $i => $q) {
            PracticeAttempt::create(['practice_session_id' => $s->id, 'student_id' => $this->ravi->id, 'unit_id' => $unit, 'question_id' => $q->id, 'level' => 1, 'correct' => $i < 2]);
        }
        $map = $this->getJson("/api/v1/units/{$unit}/pack")->json('map');
        $this->assertSame(['building', 'new'], array_column($map['nodes'], 'state'));
        $this->assertSame($this->lens->id, $map['weakest']);
        $this->assertSame('leads to', $map['links'][0]['label']); // syllabus order until a map is made

        $this->actingAs(User::factory()->hqAdmin()->create())->post("/hq/topics/{$this->lens->id}/concept-map")->assertRedirect()->assertSessionHasNoErrors();
        Sanctum::actingAs($this->ravi, ['study']);
        $links = $this->getJson("/api/v1/units/{$unit}/pack")->json('map.links');
        $this->assertSame([['source' => $this->lens->id, 'target' => $this->mirror->id, 'label' => 'needs the sign convention']], $links);
    }

    public function test_past_paper_analysis_counts_years_and_types_and_shows_where_the_student_stands(): void
    {
        $exam = $this->units['Physics']->subject->exam;
        $pattern = Pattern::create(['topic_id' => $this->lens->id, 'code' => 'pos', 'name' => 'Image position', 'is_active' => true]);
        foreach ([2024 => 2, 2025 => 1] as $year => $n) {
            $paper = PastPaper::create(['exam_id' => $exam->id, 'year' => $year, 'session' => 'main', 'source' => 'official', 'status' => 'ready', 'paper_path' => "papers/{$year}.pdf"]);
            foreach (range(1, $n) as $i) {
                PastQuestion::create(['past_paper_id' => $paper->id, 'number' => $i, 'stem' => "Q{$year}-{$i}", 'topic_id' => $this->lens->id, 'pattern_name' => 'Image position', 'fingerprint' => md5("{$year}{$i}")]);
            }
        }
        $pp = $this->getJson("/api/v1/units/{$this->lens->unit_id}/pack")->json('past_papers');
        $this->assertSame(3, $pp['total']);
        $this->assertSame([['year' => 2024, 'questions' => 2], ['year' => 2025, 'questions' => 1]], $pp['years']);
        $this->assertSame(['name' => 'Image position', 'asked' => 3, 'years' => [2024, 2025], 'you' => 'not_met'], $pp['types'][0]);
        $this->assertNotNull($pattern->id);
    }
}
