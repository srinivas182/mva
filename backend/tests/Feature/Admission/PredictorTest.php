<?php

namespace Tests\Feature\Admission;

use App\Models\ClosingRank;
use App\Models\Exam;
use App\Models\ScoreRank;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\Admission\Predictor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 22C: after results and the college predictor — bands, categories, estimates and HQ imports. */
class PredictorTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()->subDays(10),
            'admission_profile' => ['state' => 'karnataka', 'category' => '2a', 'rural' => 'yes', 'kannada' => 'no', 'income' => '2_5_to_8'],
        ]);
        Sanctum::actingAs($this->student);
        $csv = "institute,course,quota,category,round,closing_rank\n"
            ."College A,MBBS,AIQ,OPEN,1,900\nCollege A,MBBS,AIQ,OPEN,2,1000\n"     // final round 1000
            ."College B,MBBS,AIQ,OPEN,2,1300\nCollege C,MBBS,AIQ,OPEN,2,1600\n"
            ."College D,MBBS,AIQ,OBC-NCL,2,2100\nCollege D,MBBS,AIQ,OPEN,2,1100\n"
            ."College E,MBBS,AIQ,OPEN,2,800\nCollege F,BDS,AIQ,SC,2,50000\nCollege G,MBBS,AIQ,OPEN,2,1100\n";
        app(Predictor::class)->importClosing('mcc', 2026, $csv);
    }

    public function test_bands_use_the_final_round_and_the_easiest_seat_type_for_the_student(): void
    {
        $r = $this->getJson('/api/v1/admission/predict?counselling=mcc&rank=1250')->assertOk();
        $this->assertSame('OBC-NCL', $r->json('category')); // 2A → central OBC-NCL
        $rows = collect($r->json('rows'))->keyBy('institute');
        $this->assertSame('safe', $rows['College D']['band']);    // 1250 / 2100 = 0.60 via OBC-NCL
        $this->assertSame('OBC-NCL', $rows['College D']['category']);
        $this->assertSame('likely', $rows['College B']['band']);  // 0.96
        $this->assertSame('safe', $rows['College C']['band']);    // 0.78
        $this->assertSame('reach', $rows['College G']['band']);   // 1.14
        $this->assertFalse($rows->has('College A'));             // final round 1000: 1.25, beyond reach
        $this->assertSame(['College C', 'College D', 'College B', 'College G'], $rows->keys()->all()); // safe first (most competitive first), then likely, then reach
        $this->assertFalse($rows->has('College E'));             // closing 800: out of reach
        $this->assertFalse($rows->has('College F'));             // SC seats not for this student
        $this->assertSame(2026, $r->json('year'));
        $this->assertStringContainsString('not a promise', $r->json('note'));
    }

    public function test_kea_categories_include_general_merit_and_the_general_variant(): void
    {
        $svc = app(Predictor::class);
        $this->assertSame('2AR', $svc->defaultCategory($this->student->load('profile'), 'kea'));
        $svc->importClosing('kea', 2026, "institute,course,category,closing_rank\nK1,MBBS,GM,5000\nK2,MBBS,2AR,6000\nK3,MBBS,2AG,5000\nK4,MBBS,1G,9000\nK5,MBBS,GMR,4000\n");
        $rows = collect($this->getJson('/api/v1/admission/predict?counselling=kea&rank=4500')->assertOk()->json('rows'))->pluck('category', 'institute');
        $this->assertSame(['K1' => 'GM', 'K2' => '2AR', 'K3' => '2AG', 'K5' => 'GMR'], $rows->sortKeys()->all());
        $this->assertFalse($rows->has('K4'));
        $this->getJson('/api/v1/admission/predict?counselling=kea&rank=4500&category=XYZ')->assertStatus(422);
    }

    public function test_before_results_the_rank_is_estimated_from_the_latest_full_mock_and_marked(): void
    {
        ScoreRank::query()->insert(collect([[650, 2500], [600, 16000], [540, 52000]])->map(fn ($p) => ['exam' => 'neet', 'year' => 2026, 'marks' => $p[0], 'rank' => $p[1], 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()])->all());
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        TestAttempt::create(['student_id' => $this->student->id, 'exam_id' => $exam->id, 'kind' => 'mock', 'title' => 'Full mock · NEET UG', 'paper' => [], 'minutes' => 180,
            'started_at' => now()->subDay(), 'deadline_at' => now()->subDay()->addHours(3), 'submitted_at' => now()->subDay(), 'status' => 'submitted', 'score' => 625, 'max_score' => 720]);

        $neet = $this->getJson('/api/v1/admission/results')->assertOk()->json('exams.0');
        $this->assertTrue($neet['result']['estimate']);
        $this->assertSame(625, $neet['result']['marks']);
        $this->assertSame(9250, $neet['result']['rank']); // halfway between 650 → 2,500 and 600 → 16,000
        $this->assertSame(['kea', 'mcc'], $neet['counsellings']);
        $this->assertSame('mcc', $neet['predict'][1]['counselling']);

        // The real result replaces the estimate.
        $real = $this->putJson('/api/v1/admission/results', ['exam' => 'neet', 'marks' => 600])->assertOk()->json('exams.0.result');
        $this->assertFalse($real['estimate']);
        $this->assertSame(16000, $real['rank']);
        $this->putJson('/api/v1/admission/results', ['exam' => 'neet'])->assertUnprocessable();
    }

    public function test_hq_imports_official_files_and_bad_files_are_refused(): void
    {
        $hq = User::factory()->hqAdmin()->create();
        $good = UploadedFile::fake()->createWithContent('josaa.csv', "Institute,Course,Quota,Category,Gender,Round,Opening_Rank,Closing_Rank\nNIT X,CSE,OS,OPEN,Female-only (including Supernumerary),6,1200,4500\nNIT X,CSE,OS,OPEN,Gender-Neutral,6,800,3000\n");
        $this->actingAs($hq)->post('/hq/admission/closing', ['counselling' => 'josaa', 'year' => 2026, 'file' => $good])->assertSessionHasNoErrors();
        $this->assertSame(1, ClosingRank::query()->where('counselling', 'josaa')->where('gender', 'female')->count());
        $this->assertSame(2, ClosingRank::query()->where('counselling', 'josaa')->count());

        Sanctum::actingAs($this->student);
        $this->assertCount(1, $this->getJson('/api/v1/admission/predict?counselling=josaa&rank=3500&category=OPEN')->json('rows')); // neutral: reach
        $female = $this->getJson('/api/v1/admission/predict?counselling=josaa&rank=3500&category=OPEN&gender=female')->json('rows.0');
        $this->assertSame('female', $female['gender']);
        $this->assertSame('safe', $female['band']);

        $bad = UploadedFile::fake()->createWithContent('bad.csv', "name,rank\nA,1\n");
        $this->actingAs($hq)->post('/hq/admission/closing', ['counselling' => 'mcc', 'year' => 2026, 'file' => $bad])->assertStatus(422);
        $curve = UploadedFile::fake()->createWithContent('neet.csv', "marks,rank\n650,2500\n600,16000\n");
        $this->actingAs($hq)->post('/hq/admission/curves', ['exam' => 'neet', 'year' => 2026, 'file' => $curve])->assertSessionHasNoErrors();
        $this->assertSame(2, ScoreRank::query()->count());
        $this->actingAs($hq)->get('/hq/admission')->assertOk()->assertInertia(fn ($p) => $p->has('closing', 2)->has('curves', 1));
    }
}
