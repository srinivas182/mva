<?php

namespace Tests\Feature\Exams;

use App\Models\BatchTest;
use App\Models\OmrSheet;
use App\Models\TestAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

/** Sprint 14B: paper tests with MVA answer sheets read from a phone photo; doubts are asked, never guessed. */
class PaperTestsTest extends TestCase
{
    use BuildsCollege, FakesAiMedia, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpCollege();
        $this->fakeAiMedia();
    }

    /** A reading: every question A (the right answer here) except the slips we choose. */
    private function reading(int $code, int $n, array $special = []): array
    {
        $marks = [];
        for ($q = 1; $q <= $n; $q++) {
            [$marked, $doubt] = $special[$q] ?? [['A'], null];
            $marks[] = ['question' => $q, 'marked' => $marked, 'fill' => [0.9, 0, 0, 0], 'doubt' => $doubt];
        }

        return ['ok' => true, 'code' => $code, 'problem' => null, 'marks' => $marks];
    }

    public function test_a_student_prints_writes_photographs_and_confirms_a_paper_test(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        Sanctum::actingAs($asha, ['study']);
        $unit = $this->units['Physics'];
        $p = $this->postJson('/api/v1/paper-tests', ['kind' => 'chapter', 'exam_id' => $unit->subject->exam_id, 'unit_id' => $unit->id])->assertOk()->json('paper');
        $this->assertSame([15, 'printed', null], [$p['questions'], $p['sheet']['status'], $p['read']]);
        $sheet = OmrSheet::query()->sole();
        $this->assertSame($p['id'], $sheet->test_attempt_id);
        // The same paper again while it is open; the links work without the app's token.
        $this->assertSame($p['id'], $this->postJson('/api/v1/paper-tests', ['kind' => 'chapter', 'exam_id' => $unit->subject->exam_id, 'unit_id' => $unit->id])->json('paper.id'));
        $pdf = $this->get($p['paper_url'])->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringStartsWith('%PDF', $this->get($p['sheet_url'])->assertOk()->getContent());
        $this->get(route('api.paper.questions', ['attempt' => $p['id']]))->assertForbidden(); // unsigned

        // A photo the reader cannot use comes back in plain words; another sheet is refused.
        $photo = fn () => UploadedFile::fake()->image('sheet.jpg', 1200, 1700);
        $this->post("/api/v1/paper-tests/{$p['id']}/scan", ['photo' => $photo()], ['Accept' => 'application/json'])->assertJsonValidationErrors('photo');
        $this->omrReply = $this->reading($sheet->code + 1, 15);
        $this->post("/api/v1/paper-tests/{$p['id']}/scan", ['photo' => $photo()], ['Accept' => 'application/json'])->assertJsonValidationErrors('photo');

        $this->omrReply = $this->reading($sheet->code, 15, [2 => [['A', 'B'], 'two_marks'], 3 => [[], 'faint'], 4 => [['B'], null]]);
        $read = $this->post("/api/v1/paper-tests/{$p['id']}/scan", ['photo' => $photo()], ['Accept' => 'application/json'])->assertOk()->json('paper.read');
        $this->assertSame([null, 'two_marks'], [$read[1]['read'], $read[1]['doubt']]); // never guessed
        $this->assertSame('faint', $read[2]['doubt']);
        $this->assertSame('B', $read[3]['read']);

        $answers = collect($read)->mapWithKeys(fn ($r) => [$r['position'] => $r['read']])->all();
        $answers[2] = 'A'; // the student meant A
        $done = $this->postJson("/api/v1/paper-tests/{$p['id']}/confirm", ['answers' => $answers])->assertOk()->json();
        $a = TestAttempt::query()->findOrFail($done['test_id']);
        $this->assertSame('submitted', $a->status);
        $this->assertSame(13 * 4 - 1, $a->score); // 13 right, Q4 wrong, Q3 blank
        $this->assertSame(['two_marks' => 1, 'faint' => 1], $a->analysis['slips']);
        $this->assertSame('omr', $a->analysis['mode']);
        $this->assertSame('done', $sheet->fresh()->status);
        $this->post("/api/v1/paper-tests/{$p['id']}/scan", ['photo' => $photo()], ['Accept' => 'application/json'])->assertStatus(409);

        // Another student cannot open it.
        Sanctum::actingAs($this->student('+919822222222', 'Ravi'), ['study']);
        $this->getJson("/api/v1/paper-tests/{$p['id']}")->assertNotFound();
    }

    public function test_a_lecturer_prints_a_class_paper_test_and_marks_it_from_photos(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->join($asha);
        $this->join($ravi);
        $unit = $this->units['Physics'];
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/paper", ['kind' => 'chapter', 'exam_id' => $unit->subject->exam_id, 'unit_id' => $unit->id])
            ->assertRedirect();
        $t = BatchTest::query()->sole();
        $this->assertSame(['paper', 15], [$t->mode, $t->paper['count']]);
        $sheets = OmrSheet::query()->where('batch_test_id', $t->id)->get()->keyBy('student_id');
        $this->assertCount(2, $sheets);

        $base = "/faculty/batches/{$this->batch->id}/tests/{$t->id}";
        $this->assertStringStartsWith('%PDF', $this->get("{$base}/paper.pdf")->assertOk()->getContent());
        $this->get("{$base}/sheets.pdf")->assertOk();

        $this->omrReply = $this->reading($sheets[$asha->id]->code, 15, [5 => [['B'], null]]);
        $this->post("{$base}/scan", ['photos' => [UploadedFile::fake()->image('asha.jpg', 1200, 1700)]])->assertSessionHasNoErrors()
            ->assertSessionHas('scan', fn ($s) => $s[0]['ok'] && $s[0]['name'] === 'Asha');
        $page = $this->get($base)->assertOk()->viewData('page')['props'];
        $row = collect($page['sheets'])->firstWhere('name', 'Asha');
        $this->assertSame('read', $row['status']);

        $answers = collect($row['confirm'])->mapWithKeys(fn ($r) => [$r['position'] => $r['read']])->all();
        $this->post("{$base}/sheets/{$row['id']}", ['answers' => $answers])->assertSessionHasNoErrors();
        $attempt = TestAttempt::query()->where('student_id', $asha->id)->sole();
        $this->assertSame([$t->id, 14 * 4 - 1], [$attempt->batch_test_id, $attempt->score], json_encode($attempt->analysis['totals']));
        $this->get($base)->assertInertia(fn ($p) => $p->where('results.taken', 1)->etc());

        // Ravi's paper is the same paper (one class paper).
        $this->assertSame($t->paper['sections'][0]['question_ids'], $attempt->paper['sections'][0]['question_ids']);
        // A sheet from another test is refused.
        $this->omrReply = $this->reading(999_999, 15);
        $this->post("{$base}/scan", ['photos' => [UploadedFile::fake()->image('x.jpg', 1200, 1700)]])->assertSessionHas('scan', fn ($s) => ! $s[0]['ok']);
    }
}
