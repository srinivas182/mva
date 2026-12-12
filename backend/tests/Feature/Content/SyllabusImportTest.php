<?php

namespace Tests\Feature\Content;

use App\Models\Exam;
use App\Models\SyllabusImport;
use App\Models\Topic;
use App\Models\User;
use App\Services\Content\SyllabusImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsCurriculum;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class SyllabusImportTest extends TestCase
{
    use BuildsCurriculum, FakesAiMedia, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->fakeAiMedia();
    }

    public function test_hq_creates_an_exam(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create())
            ->post('/hq/exams', ['code' => 'neet-ug', 'name' => 'NEET UG', 'answer_types' => ['single'], 'marks_correct' => 4, 'marks_wrong' => -1])
            ->assertRedirect();
        $exam = Exam::firstWhere('code', 'neet-ug');
        $this->assertSame(['single'], $exam->answerTypes());
        $this->assertSame(-1, $exam->settings['marking']['wrong']);
    }

    public function test_upload_parse_edit_and_confirm_builds_the_curriculum(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);

        $this->actingAs($admin)
            ->post("/hq/exams/{$exam->id}/syllabus", ['file' => UploadedFile::fake()->create('neet.pdf', 200, 'application/pdf')])
            ->assertRedirect();
        $import = SyllabusImport::sole();
        $this->assertSame(SyllabusImport::STATUS_PARSED, $import->status);
        Storage::disk('local')->assertExists($import->file_path);

        $this->get("/hq/syllabus-imports/{$import->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->component('hq/syllabus/review')->where('import.editable', true));

        // HQ fixes a typo and removes a blank topic before confirming
        $tree = $import->tree;
        $tree['subjects'][0]['units'][0]['topics'][] = ['title' => '  '];
        $tree['subjects'][0]['units'][0]['topics'][0]['title'] = 'Reflection of light and spherical mirrors';
        $this->put("/hq/syllabus-imports/{$import->id}", ['tree' => $tree])->assertRedirect();

        $this->post("/hq/syllabus-imports/{$import->id}/confirm")->assertRedirect("/hq/exams/{$exam->id}");
        $this->assertSame(SyllabusImport::STATUS_CONFIRMED, $import->fresh()->status);
        $this->assertSame(['Physics', 'Biology'], $exam->subjects()->pluck('name')->all());
        $this->assertSame(3, Topic::count());
        $this->assertTrue(Topic::where('title', 'Reflection of light and spherical mirrors')->exists());
        $this->assertSame(3, Topic::whereNotNull('topic_group_id')->count());

        $this->get("/hq/exams/{$exam->id}")->assertOk()->assertInertia(fn ($page) => $page->component('hq/exams/show')->has('subjects', 2));
    }

    public function test_a_unit_without_topics_cannot_be_confirmed(): void
    {
        $exam = Exam::create(['code' => 'x', 'name' => 'X']);
        $import = $exam->syllabusImports()->create(['original_name' => 'a.pdf', 'file_path' => 'a.pdf', 'status' => 'parsed', 'tree' => ['subjects' => [
            ['name' => 'Physics', 'units' => [['title' => 'Optics', 'topics' => []]]],
        ]]]);
        $this->actingAs(User::factory()->hqAdmin()->create())
            ->post("/hq/syllabus-imports/{$import->id}/confirm")->assertSessionHasErrors('tree');
        $this->assertSame(0, Topic::count());
    }

    public function test_reimport_adds_new_topics_and_reports_changed_units_without_deleting(): void
    {
        $exam = $this->examWithCurriculum();
        $tree = ['subjects' => $this->sampleTree()['subjects']];
        $tree['subjects'][0]['units'][0]['text'] .= ' Prism.';
        $tree['subjects'][0]['units'][0]['topics'] = [['title' => 'Refraction through a prism']];
        $import = $exam->syllabusImports()->create(['original_name' => 'b.pdf', 'file_path' => 'b.pdf', 'status' => 'parsed', 'tree' => $tree]);

        $result = app(SyllabusImporter::class)->confirm($import, User::factory()->hqAdmin()->create());

        $this->assertSame(1, $result['topics_added']);
        $this->assertCount(1, $result['units_changed']);
        $this->assertSame(4, Topic::count(), 'old topics are kept');
    }

    public function test_only_hq_can_manage_content(): void
    {
        $exam = Exam::create(['code' => 'x', 'name' => 'X']);
        $this->get('/hq/exams')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/hq/exams')->assertForbidden();
        $this->actingAs(User::factory()->expert(['Physics'])->create())->get("/hq/exams/{$exam->id}")->assertForbidden();
        $this->actingAs(User::factory()->hqAdmin()->create())->get('/hq/exams')->assertOk();
    }

    public function test_non_pdf_upload_is_rejected(): void
    {
        $exam = Exam::create(['code' => 'x', 'name' => 'X']);
        $this->actingAs(User::factory()->hqAdmin()->create())
            ->post("/hq/exams/{$exam->id}/syllabus", ['file' => UploadedFile::fake()->create('a.docx', 10, 'application/msword')])
            ->assertSessionHasErrors('file');
    }
}
