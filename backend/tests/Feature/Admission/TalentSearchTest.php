<?php

namespace Tests\Feature\Admission;

use App\Enums\ReviewStatus;
use App\Models\Exam;
use App\Models\Package;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Subscription;
use App\Models\TalentEntry;
use App\Models\TalentSearch;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use App\Services\Admission\TalentSearches;
use Database\Seeders\ExamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 22E: the free talent search — one paper for all, light proctoring, flags, seats by need. */
class TalentSearchTest extends TestCase
{
    use RefreshDatabase;

    private TalentSearch $search;

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok']]])]);
        $this->seed(ExamSeeder::class);
        $neet = Exam::query()->where('code', 'neet-ug')->sole();
        $subject = Subject::create(['exam_id' => $neet->id, 'name' => 'Physics', 'position' => 1]);
        $unit = Unit::create(['subject_id' => $subject->id, 'label' => 'Unit 1', 'title' => 'Ray optics', 'position' => 1]);
        $topic = Topic::create(['unit_id' => $unit->id, 'title' => 'Thin lens', 'position' => 1]);
        foreach (range(1, 12) as $n) {
            $this->ids[] = Question::create([
                'topic_id' => $topic->id, 'level' => 3, 'answer_type' => 'single', 'stem' => "Talent question {$n}",
                'options' => [['label' => 'A', 'text' => "Right {$n}", 'is_correct' => true], ['label' => 'B', 'text' => "Wrong {$n}", 'is_correct' => false], ['label' => 'C', 'text' => "Other {$n}", 'is_correct' => false], ['label' => 'D', 'text' => "Else {$n}", 'is_correct' => false]],
                'status' => ReviewStatus::Approved, 'fingerprint' => md5("t{$n}"), 'version' => 1,
            ])->id;
        }
        $package = Package::query()->first() ?? Package::create(['code' => 'year', 'name' => 'Full year', 'months' => 12, 'price_inr' => 0, 'is_active' => true]);
        $this->search = TalentSearch::create([
            'title' => 'Mayura Talent Search 2027', 'exam_id' => $neet->id, 'opens_at' => now()->subHour(), 'closes_at' => now()->addDay(),
            'seats' => 2, 'award_days' => 365, 'package_id' => $package->id, 'sponsor' => 'Demo CSR Trust', 'status' => 'draft',
            'paper' => ['sections' => [['label' => 'Physics', 'subject' => 'Physics', 'types' => ['single'], 'question_ids' => $this->ids]], 'marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0], 'minutes' => 30],
        ]);
    }

    private function student(string $phone, string $name, string $income): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => $name]);
        StudentProfile::create(['student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now(),
            'admission_profile' => ['income' => $income]]);

        return $s;
    }

    /** Takes the test: $right answers correct, the rest wrong, each answer after $seconds. */
    private function take(Student $s, int $right, int $seconds = 40, int $away = 0): int
    {
        Sanctum::actingAs($s);
        $test = $this->postJson("/api/v1/admission/talent/{$this->search->id}/start")->assertOk()->json('test');
        $this->assertSame('talent', $test['kind']);
        foreach (range(1, $away) as $i) {
            if ($away) {
                $this->postJson("/api/v1/admission/talent/away/{$test['id']}")->assertOk();
            }
        }
        $responses = collect($this->ids)->values()->map(fn ($id, $i) => ['question_id' => $id, 'answer' => $i < $right ? 'A' : 'B', 'visited' => true, 'seconds' => $seconds])->all();
        $this->postJson("/api/v1/tests/{$test['id']}/submit", ['responses' => $responses])->assertOk();

        return $test['id'];
    }

    public function test_everyone_gets_the_same_paper_once_and_sees_only_their_own_result(): void
    {
        app(TalentSearches::class)->tick();
        $this->assertSame('open', $this->search->fresh()->status);
        $a = $this->student('+919800000001', 'Asha', 'below_2_5');
        $b = $this->student('+919800000002', 'Ravi', '2_5_to_8');

        Sanctum::actingAs($a);
        $list = $this->getJson('/api/v1/admission/talent')->assertOk()->json('searches');
        $this->assertSame('open', $list[0]['state']);
        $this->assertStringContainsString('No camera', $list[0]['rules']);
        $first = $this->postJson("/api/v1/admission/talent/{$this->search->id}/start")->assertOk()->json('test');
        $again = $this->postJson("/api/v1/admission/talent/{$this->search->id}/start")->assertOk()->json('test');
        $this->assertSame($first['id'], $again['id']); // resumes, never a second paper
        Sanctum::actingAs($b);
        $other = $this->postJson("/api/v1/admission/talent/{$this->search->id}/start")->assertOk()->json('test');
        $this->assertSame(collect($first['sections'][0]['questions'])->pluck('id')->all(), collect($other['sections'][0]['questions'])->pluck('id')->all());

        $this->take($a, 10);
        Sanctum::actingAs($a);
        $mine = $this->getJson('/api/v1/admission/talent')->json('searches.0');
        $this->assertSame('done', $mine['state']);
        $this->assertSame(38, $mine['result']['score']); // 10 × 4 − 2
        $this->assertArrayNotHasKey('rank', $mine['result']);
        $this->postJson("/api/v1/admission/talent/{$this->search->id}/start")->assertOk(); // finished stays finished
        $this->assertSame(1, TalentEntry::query()->where('student_id', $a->id)->count());
    }

    public function test_light_proctoring_flags_and_seats_go_to_top_scorers_by_need(): void
    {
        $svc = app(TalentSearches::class);
        $svc->open($this->search);
        $rich = $this->student('+919800000011', 'Top but well off', 'above_10');
        $poor = $this->student('+919800000012', 'High and in need', 'below_2_5');
        $mid = $this->student('+919800000013', 'Middle', '2_5_to_8');
        $away = $this->student('+919800000014', 'Left the screen', 'below_2_5');
        $fast = $this->student('+919800000015', 'Too fast', 'below_2_5');
        $this->take($rich, 12);
        $this->take($poor, 11);
        $this->take($mid, 10);
        $this->take($away, 12, 40, 4);
        $this->take($fast, 12, 3);
        $copyA = $this->student('+919800000016', 'Copy A', 'below_2_5');
        $copyB = $this->student('+919800000017', 'Copy B', 'below_2_5');
        $this->take($copyA, 8);
        $this->take($copyB, 8);

        $svc->close($this->search->fresh());
        $flags = TalentEntry::query()->with('student')->get()->mapWithKeys(fn ($e) => [$e->student->name => $e->flags ?? []]);
        $this->assertStringContainsString('Left the test screen 4 times', $flags['Left the screen'][0]);
        $this->assertStringContainsString('Very fast', $flags['Too fast'][0]);
        $this->assertSame([], $flags['High and in need']);
        $this->assertSame([], $flags['Top but well off']); // the same right answers are expected
        $this->assertStringContainsString('same wrong answers', $flags['Copy A'][0]);
        $this->assertStringContainsString('same wrong answers', $flags['Copy B'][0]);

        // Pool = the top 4 clean scores (rich 48, poor 43, mid 38); seats by need: the two lowest income bands win.
        $this->assertSame(2, $svc->award($this->search->fresh()));
        $won = TalentEntry::query()->with('student')->where('award', 'awarded')->get()->map(fn ($e) => $e->student->name)->sort()->values()->all();
        $this->assertSame(['High and in need', 'Middle'], $won);
        $winner = Student::query()->where('name', 'High and in need')->sole();
        $this->assertTrue(Subscription::query()->where('student_id', $winner->id)->where('source', 'talent')->exists());
        Sanctum::actingAs($winner);
        $this->assertSame('awarded', $this->getJson('/api/v1/admission/talent')->json('searches.0.state'));
    }

    public function test_hq_creates_reviews_flags_and_awards(): void
    {
        $hq = User::factory()->hqAdmin()->create();
        $neet = Exam::query()->where('code', 'neet-ug')->sole();
        $this->actingAs($hq)->post('/hq/admission/talent', ['title' => 'District search', 'exam_id' => $neet->id, 'opens_at' => now()->addDay()->toDateTimeString(),
            'closes_at' => now()->toDateTimeString(), 'seats' => 5, 'award_days' => 365])->assertSessionHasErrors('closes_at');
        $this->actingAs($hq)->post('/hq/admission/talent', ['title' => 'District search', 'exam_id' => $neet->id, 'opens_at' => now()->addDay()->toDateTimeString(),
            'closes_at' => now()->addDays(2)->toDateTimeString(), 'seats' => 5, 'award_days' => 365])->assertSessionHasNoErrors();

        $this->actingAs($hq)->post("/hq/admission/talent/{$this->search->id}/award")->assertStatus(409); // not closed yet
        $this->actingAs($hq)->post("/hq/admission/talent/{$this->search->id}/open")->assertSessionHasNoErrors();
        $s = $this->student('+919800000021', 'Kiran', 'below_2_5');
        $this->take($s, 12, 40, 5);
        $this->actingAs($hq)->post("/hq/admission/talent/{$this->search->id}/close")->assertSessionHasNoErrors();
        $entry = TalentEntry::query()->sole();
        $this->assertNotEmpty($entry->flags);
        $this->actingAs($hq)->get('/hq/admission')->assertOk()->assertInertia(fn ($p) => $p->where('talent.1.list.0.away', 5));
        $this->actingAs($hq)->post("/hq/admission/talent-entries/{$entry->id}/clear")->assertSessionHasNoErrors();
        $this->actingAs($hq)->post("/hq/admission/talent/{$this->search->id}/award")->assertSessionHasNoErrors();
        $this->assertSame('awarded', $entry->fresh()->award);
    }
}
