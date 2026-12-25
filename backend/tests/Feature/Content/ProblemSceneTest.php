<?php

namespace Tests\Feature\Content;

use App\Models\Exam;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Media\SceneValidator;
use Database\Seeders\DemoPracticeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 18D: problem scenes on questions — valid, model-free, editable in review. */
class ProblemSceneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $physics = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        Unit::create(['subject_id' => $physics->id, 'label' => 'Unit 9', 'title' => 'Ray optics and optical instruments', 'position' => 9]);
        (new DemoPracticeSeeder)->run();
    }

    public function test_demo_scene_is_valid_and_review_can_set_reject_and_remove_scenes(): void
    {
        $q = Question::query()->whereNotNull('scene')->firstOrFail();
        $this->assertSame([], app(SceneValidator::class)->validate($q->scene));

        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin);
        $other = Question::query()->whereNull('scene')->firstOrFail();
        $this->post("/review/questions/{$other->id}/scene", ['scene' => json_encode($q->scene)])->assertSessionHasNoErrors();
        $this->assertSame('rays', $other->fresh()->scene['objects'][0]['kind']);

        $withModel = $q->scene;
        $withModel['objects'][] = ['id' => 'm', 'kind' => 'model', 'modelId' => 1, 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => 1];
        $this->post("/review/questions/{$other->id}/scene", ['scene' => json_encode($withModel)])->assertSessionHasErrors('scene');
        $this->post("/review/questions/{$other->id}/scene", ['scene' => '{not json'])->assertSessionHasErrors('scene');
        $this->post("/review/questions/{$other->id}/scene", ['scene' => ''])->assertSessionHasNoErrors();
        $this->assertNull($other->fresh()->scene);
    }
}
