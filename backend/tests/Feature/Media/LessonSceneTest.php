<?php

namespace Tests\Feature\Media;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\LessonScene;
use App\Models\ModelAsset;
use App\Models\TopicGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class LessonSceneTest extends TestCase
{
    use FakesAiMedia, RefreshDatabase;

    private ContentItem $script;

    private ModelAsset $lens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAiMedia();
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Thin lens formula']);
        $this->script = ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['scenes' => [
            ['order' => 1, 'narration' => str_repeat('light bends ', 12), 'visual' => 'A convex lens', 'models_needed' => ['Convex lens'], 'checkpoint_question' => null],
            ['order' => 2, 'narration' => 'Rays meet at the focus.', 'visual' => 'Ray diagram', 'models_needed' => [], 'checkpoint_question' => 'Where do rays meet?'],
        ]]]);
        $this->lens = ModelAsset::create(['name' => 'Convex lens', 'subject' => 'Physics', 'original_path' => 'a.glb', 'status' => 'checked', 'parts' => ['Lens']]);
        ModelAsset::create(['name' => 'Animal cell', 'subject' => 'Biology', 'original_path' => 'b.glb', 'status' => 'approved']);
    }

    private function validDoc(array $patch = []): array
    {
        return array_replace([
            'version' => 1, 'duration' => 12, 'background' => '#eef3f4', 'camera' => 'front',
            'objects' => [
                ['id' => 'lens', 'kind' => 'model', 'modelId' => $this->lens->id, 'position' => [0, 0, 0], 'rotation' => [0, 90, 0], 'scale' => 1.5],
                ['id' => 'label-1', 'kind' => 'label', 'text' => 'Convex lens', 'position' => [0, 2, 0], 'target' => ['object' => 'lens', 'part' => 'Lens']],
                ['id' => 'rays', 'kind' => 'rays', 'optic' => 'convex_lens', 'focalLength' => 10, 'objectDistance' => 20, 'objectHeight' => 3, 'position' => [0, 0, 0.5]],
            ],
            'events' => [
                ['t' => 1, 'action' => 'show', 'target' => 'label-1'],
                ['t' => 3, 'action' => 'highlight', 'target' => 'lens', 'part' => 'Lens', 'color' => '#f2b233'],
                ['t' => 6, 'action' => 'camera', 'preset' => 'close_up'],
            ],
        ], $patch);
    }

    public function test_ai_drafts_every_scene_with_subject_models_and_a_suggested_length(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post("/lessons/{$this->script->id}/draft")->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, '2 scene'));

        $first = LessonScene::where('scene_index', 0)->sole();
        $this->assertSame('ai', $first->drafted_by);
        $this->assertSame('draft', $first->status);
        $this->assertSame(11.0, $first->duration, '24 words at 2.4 words a second plus a second');
        $this->assertSame([$this->lens->id], $first->modelIds(), 'only Physics models are offered for a Physics lesson');
        $this->assertSame(1, $first->versions()->count());

        $this->get("/lessons/{$this->script->id}")->assertOk()->assertInertia(fn ($p) => $p->component('hq/lessons/show')->where('scenes.0.built.status', 'draft'));
        $this->get('/lessons')->assertOk()->assertInertia(fn ($p) => $p->component('hq/lessons/index')->where('lessons.0.built', 2));
        $this->get("/lessons/{$this->script->id}/scenes/1")->assertOk()->assertInertia(fn ($p) => $p->component('hq/lessons/builder')
            ->where('script.checkpoint_question', 'Where do rays meet?')->has('library', 1));
    }

    public function test_saving_validates_and_versions_the_scene(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create());
        $url = "/lessons/{$this->script->id}/scenes/0";
        $this->put($url, ['doc' => $this->validDoc()])->assertSessionHasNoErrors();
        $this->put($url, ['doc' => $this->validDoc(['duration' => 15])])->assertSessionHasNoErrors();
        $scene = LessonScene::sole();
        $this->assertSame(2, $scene->version);
        $this->assertSame(15.0, $scene->duration);

        $bad = $this->validDoc();
        $bad['events'][] = ['t' => 40, 'action' => 'show', 'target' => 'nothing'];
        $bad['objects'][] = ['id' => 'x', 'kind' => 'model', 'modelId' => 9999, 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => 1];
        $this->put($url, ['doc' => $bad])->assertSessionHasErrors('doc');
        $errors = session('errors')->get('doc');
        $this->assertTrue(collect($errors)->contains(fn ($e) => str_contains($e, 'outside the scene')));
        $this->assertTrue(collect($errors)->contains(fn ($e) => str_contains($e, 'not in the library')));
        $this->assertSame(2, $scene->fresh()->version);

        $this->put("/lessons/{$this->script->id}/scenes/5", ['doc' => $this->validDoc()])->assertNotFound();
    }

    public function test_review_flow_needs_approved_models_and_the_right_expert(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $base = "/lessons/{$this->script->id}/scenes/0";
        $this->actingAs($admin)->put($base, ['doc' => $this->validDoc()]);
        $this->post("{$base}/submit")->assertSessionHasNoErrors();
        $scene = LessonScene::sole();
        $this->assertSame('in_review', $scene->status);

        $this->actingAs(User::factory()->expert(['Biology'])->create())->post("{$base}/decision", ['decision' => 'approve'])->assertForbidden();

        $physics = User::factory()->expert(['Physics'])->create();
        $this->actingAs($physics)->post("{$base}/decision", ['decision' => 'approve'])->assertSessionHasErrors('scene');
        $this->assertStringContainsString('Convex lens', session('errors')->first('scene'));

        $this->lens->update(['status' => 'approved']);
        $this->post("{$base}/decision", ['decision' => 'changes'])->assertSessionHasErrors('comment');
        $this->post("{$base}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $scene->fresh()->status);
        $this->assertSame(['submitted', 'approved'], $scene->decisions()->reorder('id')->pluck('decision')->all());

        // experts cannot edit, and editing an approved scene sends it back to draft
        $this->put($base, ['doc' => $this->validDoc()])->assertForbidden();
        $this->actingAs($admin)->put($base, ['doc' => $this->validDoc(['duration' => 14])]);
        $this->assertSame('draft', $scene->fresh()->status);
    }

    public function test_redraft_keeps_approved_scenes_safe(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post("/lessons/{$this->script->id}/draft", ['index' => 0]);
        LessonScene::sole()->update(['status' => 'approved']);
        $this->post("/lessons/{$this->script->id}/draft", ['index' => 0, 'overwrite' => true])->assertSessionHas('success', fn ($m) => str_contains($m, 'approved'));
        $this->assertSame(1, LessonScene::sole()->version);
    }

    public function test_experts_see_only_their_subject_lessons(): void
    {
        $this->actingAs(User::factory()->expert(['Biology'])->create());
        $this->get('/lessons')->assertInertia(fn ($p) => $p->has('lessons', 0));
        $this->get("/lessons/{$this->script->id}/scenes/0")->assertForbidden();
        $this->post("/lessons/{$this->script->id}/draft")->assertForbidden();
    }
}
