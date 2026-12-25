<?php

namespace Tests\Feature\Media;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\ModelAsset;
use App\Models\ModelRequest;
use App\Models\TopicGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class ModelLibraryTest extends TestCase
{
    use FakesAiMedia, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->fakeAiMedia();
    }

    private function script(string $subject, string $title, array $models, ReviewStatus $status = ReviewStatus::InReview): void
    {
        $group = TopicGroup::create(['subject' => $subject, 'title' => $title]);
        ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::LessonScript, 'status' => $status,
            'body' => ['scenes' => [['order' => 1, 'narration' => 'n', 'visual' => 'v', 'models_needed' => $models, 'checkpoint_question' => null]]]]);
    }

    private function glb(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('lens.glb', 'glTF'.str_repeat('x', 100));
    }

    public function test_shopping_list_merges_models_across_topics_and_writes_prompts(): void
    {
        $this->script('Physics', 'Thin lens formula', ['Convex lens', 'object arrow']);
        $this->script('Physics', 'Power of a lens', ['convex lens ', 'Concave lens']);
        $this->script('Biology', 'Human heart', ['human heart']);
        $this->script('Physics', 'Rejected topic', ['old model'], ReviewStatus::Rejected);

        $this->actingAs(User::factory()->hqAdmin()->create())->post('/hq/model-shopping/refresh')->assertRedirect();

        $this->assertSame(['concave lens', 'convex lens', 'human heart', 'object arrow'], ModelRequest::orderBy('key')->pluck('key')->all());
        $convex = ModelRequest::firstWhere('key', 'convex lens');
        $this->assertSame(['Thin lens formula', 'Power of a lens'], $convex->used_in);
        $this->assertSame('prompt_ready', $convex->status);
        $this->assertSame('Accurate 3D Convex lens', $convex->prompt);
        $this->assertTrue(ModelRequest::firstWhere('key', 'human heart')->high_risk);

        $this->get('/hq/model-shopping')->assertOk()->assertInertia(fn ($p) => $p->component('hq/models/shopping')->has('requests', 4)->where('quota.limit', 100));
    }

    public function test_monthly_quota_is_enforced_and_adjustable(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create())->post('/hq/model-shopping/quota', ['limit' => 1]);
        $a = ModelRequest::create(['name' => 'A', 'key' => 'a', 'status' => 'prompt_ready']);
        $b = ModelRequest::create(['name' => 'B', 'key' => 'b', 'status' => 'prompt_ready']);
        $this->post("/hq/model-shopping/{$a->id}/generated")->assertSessionHasNoErrors();
        $this->assertSame('generated', $a->fresh()->status);
        $this->post("/hq/model-shopping/{$b->id}/generated")->assertSessionHasErrors('quota');
    }

    public function test_upload_optimises_a_heavy_model_into_budget(): void
    {
        $request = ModelRequest::create(['name' => 'Convex lens', 'key' => 'convex lens', 'subject' => 'Physics', 'prompt' => 'p', 'status' => 'generated']);
        $this->actingAs(User::factory()->hqAdmin()->create())
            ->post('/models', ['file' => $this->glb(), 'source' => 'cgtrader_ai', 'request_id' => $request->id])->assertRedirect();

        $asset = ModelAsset::sole();
        $this->assertSame('checked', $asset->status);
        $this->assertSame(45000, $asset->triangles);
        $this->assertSame(['Lens', 'Principal axis'], $asset->parts);
        $this->assertSame('AI-generated 3D illustration', $asset->label);
        $this->assertSame(60000, $asset->inspection['original']['triangles']);
        Storage::disk('local')->assertExists($asset->original_path);
        Storage::disk('local')->assertExists($asset->optimised_path);
        $this->assertSame(['uploaded', $asset->id], [$request->fresh()->status, $request->fresh()->model_asset_id]);

        $this->get("/models/{$asset->id}/file")->assertOk()->assertHeader('Content-Type', 'model/gltf-binary');
        $this->assertSame(['front', 'side', 'top', 'three_quarter'], array_keys($asset->previews));
        $this->assertSame('png-3q', Storage::disk('local')->get($asset->previews['three_quarter']));
        $this->assertSame('looks_right', $asset->look_check['verdict']);
        $this->get("/models/{$asset->id}/preview/front")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("/models/{$asset->id}/preview/back")->assertNotFound();
        $this->get("/models/{$asset->id}")->assertOk()->assertInertia(fn ($p) => $p->component('hq/models/show')->where('model.status', 'checked'));
    }

    public function test_without_the_optimiser_an_over_budget_model_needs_fixing_and_cannot_be_approved(): void
    {
        $this->optimiserMissing = true;
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post('/models', ['file' => $this->glb(), 'source' => 'cgtrader_ai', 'subject' => 'Physics', 'name' => 'Prism']);
        $asset = ModelAsset::sole();
        $this->assertSame('needs_fix', $asset->status);
        $this->assertNull($asset->optimised_path);
        $this->post("/models/{$asset->id}/review", ['decision' => 'approve'])->assertSessionHasErrors('model');
    }

    public function test_without_the_renderer_there_are_no_previews_but_the_model_is_still_checked(): void
    {
        $this->rendererMissing = true;
        $this->actingAs(User::factory()->hqAdmin()->create())->post('/models', ['file' => $this->glb(), 'source' => 'cgtrader_ai', 'subject' => 'Physics', 'name' => 'Lens']);
        $asset = ModelAsset::sole();
        $this->assertSame('checked', $asset->status);
        $this->assertNull($asset->previews);
        $this->assertNull($asset->look_check);
    }

    public function test_only_glb_files_are_accepted(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create())
            ->post('/models', ['file' => UploadedFile::fake()->createWithContent('lens.obj', 'v 0 0 0'), 'source' => 'other'])
            ->assertSessionHasErrors('file');
    }

    public function test_anatomy_models_need_a_subject_expert(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post('/models', ['file' => $this->glb(), 'source' => 'cgtrader_ai', 'subject' => 'Biology', 'name' => 'Human heart', 'high_risk' => true]);
        $heart = ModelAsset::sole();

        $this->post("/models/{$heart->id}/review", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs(User::factory()->expert(['Physics'])->create())->post("/models/{$heart->id}/review", ['decision' => 'approve'])->assertForbidden();

        $bio = User::factory()->expert(['Biology'])->create();
        $this->actingAs($bio)->post("/models/{$heart->id}/review", ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->post("/models/{$heart->id}/review", ['decision' => 'approve', 'note' => 'Chambers and valves correct'])->assertRedirect();
        $this->assertSame(['approved', $bio->id], [$heart->fresh()->status, $heart->fresh()->reviewed_by]);
    }

    public function test_experts_see_only_their_subjects_and_cannot_upload(): void
    {
        ModelAsset::create(['name' => 'Lens', 'subject' => 'Physics', 'original_path' => 'a', 'status' => 'checked']);
        $cell = ModelAsset::create(['name' => 'Cell', 'subject' => 'Biology', 'original_path' => 'b', 'status' => 'checked']);
        $expert = User::factory()->expert(['Physics'])->create();

        $this->actingAs($expert)->get('/models')->assertOk()->assertInertia(fn ($p) => $p->has('models', 1)->where('canUpload', false));
        $this->get("/models/{$cell->id}")->assertForbidden();
        $this->post('/models', ['file' => $this->glb(), 'source' => 'cgtrader_ai'])->assertForbidden();
    }

    public function test_free_library_models_need_a_usable_licence_and_credit(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin);
        $base = ['file' => $this->glb(), 'source' => 'open_library', 'subject' => 'Biology', 'name' => 'Animal cell'];

        $this->post('/models', $base)->assertSessionHasErrors(['licence', 'source_url']);
        $this->post('/models', $base + ['licence' => 'cc_by_nc_4', 'source_url' => 'https://sketchfab.com/3d-models/x'])->assertSessionHasErrors('licence');
        $this->post('/models', $base + ['licence' => 'cc_by_sa', 'source_url' => 'https://sketchfab.com/3d-models/x'])->assertSessionHasErrors('licence');
        $this->post('/models', $base + ['licence' => 'cc_by_4', 'source_url' => 'https://sketchfab.com/3d-models/x'])->assertSessionHasErrors('credit');
        $this->assertSame(0, ModelAsset::count());

        $this->post('/models', $base + ['licence' => 'cc_by_4', 'credit' => 'AnatoCells', 'source_url' => 'https://sketchfab.com/3d-models/animal-cell-e2fc495016ca4542b4ff424e22e62277'])->assertRedirect();
        $cell = ModelAsset::sole();
        $this->assertSame(['cc_by_4', 'AnatoCells'], [$cell->licence, $cell->credit]);
        $this->assertStringContainsString('“Animal cell” by AnatoCells, CC BY 4.0', $cell->creditLine());
        $this->assertNull($cell->licenceProblem());
        $this->post("/models/{$cell->id}/review", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $cell->fresh()->status);
    }

    public function test_approval_waits_for_the_licence_and_it_can_be_added_later(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post('/models', ['file' => $this->glb(), 'source' => 'other', 'subject' => 'Biology', 'name' => 'DNA']);
        $dna = ModelAsset::sole();
        $this->post("/models/{$dna->id}/review", ['decision' => 'approve'])->assertSessionHasErrors('licence');
        $this->get("/models/{$dna->id}")->assertInertia(fn ($p) => $p->where('model.licence_problem', 'Add the licence before approving.'));

        $this->put("/models/{$dna->id}/licence", ['licence' => 'cc_by_nd_4'])->assertSessionHasErrors('licence');
        $this->put("/models/{$dna->id}/licence", ['licence' => 'public_domain', 'source_url' => 'https://3d.nih.gov/entries/3DPX-002635'])->assertRedirect();
        $this->assertNull($dna->fresh()->creditLine()); // public domain: no credit needed
        $this->post("/models/{$dna->id}/review", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $dna->fresh()->status);

        // CGTrader models are covered by our account and need nothing extra.
        $this->post('/models', ['file' => $this->glb(), 'source' => 'cgtrader_ai', 'subject' => 'Physics', 'name' => 'Lens']);
        $this->assertSame('purchased', ModelAsset::query()->latest('id')->first()->licence);
    }
}
