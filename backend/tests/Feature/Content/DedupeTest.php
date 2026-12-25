<?php

namespace Tests\Feature\Content;

use App\Enums\ReviewStatus;
use App\Models\Exam;
use App\Models\PastPaper;
use App\Models\PastQuestion;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Topic;
use App\Services\Content\DuplicateDetector;
use App\Services\Content\QuestionIndex;
use App\Services\Learning\Practice;
use App\Support\TextFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

class DedupeTest extends TestCase
{
    use BuildsCollege, RefreshDatabase;

    private const STEM = 'A stone is dropped from the top of a tower %d m high. Taking g = 10 m/s², find the speed with which it hits the ground.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
    }

    private function question(Topic $topic, string $stem, array $extra = []): Question
    {
        return Question::create($extra + ['topic_id' => $topic->id, 'level' => 2, 'answer_type' => 'single', 'stem' => $stem,
            'options' => [['label' => 'A', 'text' => 'one value', 'is_correct' => true], ['label' => 'B', 'text' => 'another value', 'is_correct' => false, 'why_tempting' => 'Slip']],
            'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'estimated_seconds' => 60, 'status' => ReviewStatus::Approved]);
    }

    private function topics(): array
    {
        return Topic::query()->orderBy('id')->take(2)->get()->all();
    }

    public function test_same_question_with_new_numbers_shares_a_skeleton_and_family(): void
    {
        [$t] = $this->topics();
        $a = $this->question($t, sprintf(self::STEM, 20));
        $b = $this->question($t, sprintf(self::STEM, 45));
        $c = $this->question($t, 'Two lenses of power 2 D and 3 D are kept in contact. Find the power of the combination.');
        $this->assertSame($a->skeleton, $b->skeleton);
        $this->assertSame($a->family_key, $b->family_key);
        $this->assertNotSame($a->family_key, $c->family_key);
        $this->assertNotSame(TextFingerprint::hash($a->stem), TextFingerprint::hash($b->stem));
    }

    public function test_minhash_buckets_find_near_copies_but_not_strangers(): void
    {
        $base = sprintf(self::STEM, 20).' Ignore air resistance and give the answer in metres per second.';
        $reworded = str_replace('find the speed', 'calculate the speed', $base);
        $other = 'Two lenses of power 2 D and 3 D are kept in contact. Find the power of the combination and say whether it converges.';
        $shared = fn ($x, $y) => count(array_intersect_assoc(TextFingerprint::bands($x), TextFingerprint::bands($y)));
        $this->assertGreaterThan(0, $shared($base, $reworded));
        $this->assertSame(0, $shared($base, $other));
        $this->assertCount(TextFingerprint::BANDS, TextFingerprint::bands($base));
    }

    public function test_copies_are_found_across_topics_and_exams(): void
    {
        [$physics, $chemistry] = $this->topics();
        $long = 'An organic compound with molecular formula C4H10O shows optical isomerism and reacts with sodium. Identify the compound from the given choices.';
        $original = $this->question($physics, $long);
        $copy = $this->question($chemistry, $long.' ');
        $r = app(DuplicateDetector::class)->check($copy);
        $this->assertFalse($r['passed']);
        $this->assertSame([$original->id, $physics->id], [$r['similar_to']['id'], $r['similar_to']['topic_id']]);

        $paper = PastPaper::create(['exam_id' => Exam::query()->value('id'), 'year' => 2024, 'session' => 'May', 'status' => 'ready', 'paper_path' => 'p.pdf']);
        $past = PastQuestion::create(['past_paper_id' => $paper->id, 'number' => 1, 'stem' => 'Which gas is evolved when zinc reacts with dilute sulphuric acid at room temperature and normal pressure?', 'options' => ['Hydrogen', 'Oxygen']]);
        $this->assertSame(TextFingerprint::BANDS, DB::table('question_bands')->where('owner', 'p')->where('owner_id', $past->id)->count());
        $copyOfPast = $this->question($chemistry, 'Which gas is evolved when zinc reacts with dilute sulphuric acid at room temperature and normal pressure?');
        $r = app(DuplicateDetector::class)->check($copyOfPast);
        $this->assertSame(['past_question', $past->id], [$r['similar_to']['type'], $r['similar_to']['id']]);
    }

    public function test_backfill_and_scan_hold_the_newer_copy(): void
    {
        [$physics, $chemistry] = $this->topics();
        $long = 'A uniform rod of length two metres is pivoted at one end and released from the horizontal position. Find its angular speed at the lowest point.';
        $old = $this->question($physics, $long);
        $new = $this->question($chemistry, $long, ['status' => ReviewStatus::InReview]);
        DB::table('question_bands')->delete();
        Question::query()->update(['family_key' => null, 'skeleton' => null]);

        $this->artisan('mva:question-index --scan')->assertExitCode(0);
        $this->assertNotNull($old->fresh()->family_key);
        $this->assertGreaterThan(0, DB::table('question_bands')->count());
        $this->assertFalse($old->fresh()->flagged);
        $held = $new->fresh();
        $this->assertTrue($held->flagged);
        $this->assertSame($old->id, $held->checks['duplicate']['similar_to']['id']);
        $this->assertTrue(app(QuestionIndex::class)->candidates($long)['q'] !== []);
    }

    public function test_practice_keeps_a_family_to_one_question_at_a_time(): void
    {
        $unit = $this->units['Physics'];
        $topic = $unit->topics()->first();
        Question::query()->where('topic_id', $topic->id)->delete();
        $a = $this->question($topic, sprintf(self::STEM, 20));
        $b = $this->question($topic, sprintf(self::STEM, 45));
        $c = $this->question($topic, 'Two lenses of power 2 D and 3 D are kept in contact. Find the power of the combination.');
        $student = $this->student('+919800000001', 'Ravi');
        $practice = app(Practice::class);

        $s = PracticeSession::create(['student_id' => $student->id, 'unit_id' => $unit->id, 'kind' => 'practice', 'size' => 3, 'level' => 2, 'status' => 'active']);
        PracticeAttempt::create(['practice_session_id' => $s->id, 'student_id' => $student->id, 'unit_id' => $unit->id, 'question_id' => $a->id, 'level' => 2, 'correct' => false]);
        $s->update(['current_question_id' => null]);
        $this->assertSame($c->id, $practice->step($s)['question']['id']); // not $b: same question with new numbers

        $this->travel(61)->days();
        $s2 = PracticeSession::create(['student_id' => $student->id, 'unit_id' => $unit->id, 'kind' => 'practice', 'size' => 3, 'level' => 2, 'status' => 'active']);
        PracticeAttempt::create(['practice_session_id' => $s2->id, 'student_id' => $student->id, 'unit_id' => $unit->id, 'question_id' => $c->id, 'level' => 2, 'correct' => true]);
        $this->assertContains($practice->step($s2)['question']['id'], [$a->id, $b->id]); // the window has passed
    }
}
