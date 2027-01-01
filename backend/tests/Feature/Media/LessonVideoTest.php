<?php

namespace Tests\Feature\Media;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Integration;
use App\Models\LessonScene;
use App\Models\LessonVideo;
use App\Models\ModelAsset;
use App\Models\TopicGroup;
use App\Models\UsageEvent;
use App\Models\User;
use App\Services\Costs\Rates;
use App\Services\Media\VideoBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class LessonVideoTest extends TestCase
{
    use FakesAiMedia, RefreshDatabase;

    private ContentItem $script;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('media');
        $this->fakeAiMedia();
        $this->admin = User::factory()->hqAdmin()->create();
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Thin lens formula']);
        $this->script = ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['scenes' => [
            ['order' => 1, 'narration' => 'A convex lens bends light. Rays meet at the focus.', 'visual' => 'lens', 'models_needed' => ['Convex lens']],
            ['order' => 2, 'narration' => 'Move the object closer.', 'visual' => 'object', 'models_needed' => []],
        ]]]);
        ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::Traps, 'status' => ReviewStatus::Approved, 'body' => ['items' => [
            ['trap' => 'Using the mirror formula for a lens', 'why_students_fall' => 'The formulas look alike', 'how_to_avoid' => 'Lens: 1/v minus 1/u'],
            ['trap' => 'Forgetting the sign of u', 'why_students_fall' => 'Distances feel positive', 'how_to_avoid' => 'Measure from the lens against the light'],
        ]]]);
        $lens = ModelAsset::create(['name' => 'Convex lens', 'subject' => 'Physics', 'original_path' => 'models/originals/a.glb', 'status' => 'approved']);
        Storage::disk('local')->put('models/originals/a.glb', 'glTF-lens');
        foreach ([0, 1] as $i) {
            LessonScene::create(['content_item_id' => $this->script->id, 'scene_index' => $i, 'status' => 'approved', 'duration' => 3, 'doc' => [
                'version' => 1, 'duration' => 3, 'background' => '#eef3f4', 'camera' => 'front',
                'objects' => $i === 0 ? [['id' => 'm', 'kind' => 'model', 'modelId' => $lens->id, 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => 1]] : [],
                'events' => [],
            ]]);
        }
    }

    private function connectVoiceAndPresenter(): void
    {
        Integration::create(['kind' => 'voice', 'provider' => 'azure', 'credentials' => ['api_key' => 'k', 'region' => 'centralindia'], 'settings' => ['voice' => 'en-IN-NeerjaNeural', 'rate' => 0.95], 'is_active' => true]);
    }

    public function test_sample_build_uses_title_cards_timed_captions_and_a_full_ladder(): void
    {
        $this->actingAs($this->admin)->post("/lessons/{$this->script->id}/video")->assertRedirect();
        $video = LessonVideo::firstWhere('kind', 'lesson');
        $this->assertSame('ready', $video->status);
        $this->assertTrue($video->sample);
        $this->assertSame(['opening', 'scene-0', 'scene-1', 'closing'], array_column($video->plan, 'key'));
        $this->assertSame(['title', 'scene', 'scene', 'title'], array_column($video->plan, 'type'));
        $this->assertSame('Namaste! I am Kanad, your AI Physics teacher. In this lesson, we will understand Thin lens formula, step by step.', $video->settings['opening_line']);

        $scene = $this->renderCalls['render'][1];
        $this->assertSame([0.5, 2.8], array_column($scene['audio'], 'start'), 'sentences follow each other with a short gap');
        $models = (array) $scene['models'];
        $this->assertArrayHasKey((string) ModelAsset::first()->id, $models);
        Storage::disk('media')->assertExists($models[(string) ModelAsset::first()->id]);
        $this->assertSame([1280, 720, 30], [$scene['width'], $scene['height'], $scene['fps']]);

        $assembly = $this->renderCalls['assemble'][0];
        $this->assertSame([240, 360, 480, 720], $assembly['ladder']);
        $starts = array_column($video->plan, 'start');
        $second = collect($assembly['captions'])->firstWhere('text', 'Rays meet at the focus.');
        $this->assertSame(round($starts[1] + 2.8, 3), $second['start'], 'captions are shifted to the part\'s place in the video');
        $this->assertSame(0, $video->costs['last_build']['tts_characters']);

        $this->get("/videos/{$video->id}")->assertOk()->assertInertia(fn ($p) => $p->component('hq/videos/show')->where('video.sample', true)->has('video.plan', 4));
        $this->get("/videos/{$video->id}/files/master.m3u8")->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.mpegurl');
        $this->get("/videos/{$video->id}/files/240p/seg_000.ts")->assertOk();
        $this->get("/videos/{$video->id}/files/../../.env")->assertNotFound();
    }

    public function test_rebuild_reuses_unchanged_parts_and_redoes_only_the_edited_scene(): void
    {
        $this->connectVoiceAndPresenter();
        $this->actingAs($this->admin)->post("/lessons/{$this->script->id}/video");
        $video = LessonVideo::firstWhere('kind', 'lesson');
        $this->assertSame(['title', 'scene', 'scene', 'title'], array_column($video->plan, 'type'), 'no avatars: name badge cards (Sprint 27)');
        $this->assertFalse($video->sample);
        $this->assertArrayNotHasKey('avatar_seconds', $video->costs['last_build']);
        $this->assertGreaterThan(0, $video->costs['last_build']['tts_characters']);
        $first = $video->output['master'];

        $scene = LessonScene::where('scene_index', 1)->sole();
        $scene->update(['doc' => array_merge($scene->doc, ['duration' => 5])]);
        $this->renderCalls = [];
        $this->post("/lessons/{$this->script->id}/video");
        $video->refresh();

        $this->assertCount(1, $this->renderCalls['render'], 'only scene 2 is rendered again');
        $this->assertSame(['reused', 'reused', 'new', 'reused'], array_column($video->plan, 'state'));
        $this->assertSame([1, 3], [$video->costs['last_build']['segments_made'], $video->costs['last_build']['segments_reused']]);
        $this->assertSame(2, $video->version);
        Storage::disk('media')->assertMissing($first);
    }

    public function test_kannada_video_waits_for_the_switch_and_uses_the_kannada_narration_and_voice(): void
    {
        $this->connectVoiceAndPresenter();
        $this->actingAs($this->admin)->post("/lessons/{$this->script->id}/video", ['language' => 'kn'])->assertSessionHasErrors('video');
        $this->assertStringContainsString('Kannada videos are off', session('errors')->first('video'));
        $this->assertSame(0, LessonVideo::count());

        $this->get('/hq/media')->assertInertia(fn ($p) => $p->where('kannada.on', false)->where('kannada.per_minute', 1.17));
        $this->post('/hq/media/kannada', ['on' => true])->assertSessionHasNoErrors();
        $this->post("/lessons/{$this->script->id}/video", ['language' => 'kn'])->assertSessionHasErrors('video');
        $this->assertStringContainsString('Scene 1 has no Kannada narration', session('errors')->first('video'));

        $body = $this->script->body;
        $body['scenes'][0]['narration_kn'] = 'ಪೀನ ಮಸೂರ ಬೆಳಕನ್ನು ಬಾಗಿಸುತ್ತದೆ. ಕಿರಣಗಳು ನಾಭಿಯಲ್ಲಿ ಸೇರುತ್ತವೆ.';
        $body['scenes'][1]['narration_kn'] = 'ವಸ್ತುವನ್ನು ಹತ್ತಿರ ತನ್ನಿ.';
        $this->script->update(['body' => $body]);
        $this->renderCalls = [];
        $this->post("/lessons/{$this->script->id}/video", ['language' => 'kn'])->assertRedirect();
        $kn = LessonVideo::query()->where('language', 'kn')->sole();
        $this->assertSame('ready', $kn->status);
        $this->assertSame(['scene-0', 'scene-1'], array_column($kn->plan, 'key')); // English opening and closing lines left out
        $this->assertSame(['kn-IN'], array_values(array_unique($this->renderCalls['voices']))); // every line in the Kannada voice
        $this->assertSame(['ಪೀನ ಮಸೂರ ಬೆಳಕನ್ನು ಬಾಗಿಸುತ್ತದೆ.', 'ಕಿರಣಗಳು ನಾಭಿಯಲ್ಲಿ ಸೇರುತ್ತವೆ.'], VideoBuilder::sentences($body['scenes'][0]['narration_kn']));
        $this->assertSame(0, LessonVideo::query()->where('language', 'en')->count()); // the English video is separate
    }

    public function test_missing_scene_stops_the_build_with_a_clear_message(): void
    {
        LessonScene::where('scene_index', 1)->delete();
        $this->actingAs($this->admin)->post("/lessons/{$this->script->id}/video")->assertSessionHasErrors('video');
        $this->assertStringContainsString('Scene 2 is not built', session('errors')->first('video'));
    }

    public function test_trap_clips_are_made_per_trap_with_a_smaller_ladder(): void
    {
        $this->actingAs($this->admin)->post("/lessons/{$this->script->id}/trap-clips")->assertRedirect();
        $clips = LessonVideo::where('kind', 'trap')->orderBy('trap_index')->get();
        $this->assertCount(2, $clips);
        $this->assertSame('Trap: Using the mirror formula for a lens', $clips[0]->title);
        $this->assertSame('ready', $clips[0]->status);
        $this->assertSame([240, 360, 480], $this->renderCalls['assemble'][0]['ladder']);
        $doc = $this->renderCalls['render'][0]['doc'];
        $this->assertSame(['head', 'trap', 'why', 'avoid'], array_column($doc['objects'], 'id'));
        $this->assertSame(3, count($this->renderCalls['render'][0]['audio']));
        $this->get("/lessons/{$this->script->id}")->assertInertia(fn ($p) => $p->has('media.traps', 2));
    }

    public function test_expert_notes_tie_to_the_scene_and_approval_rules_hold(): void
    {
        $this->actingAs($this->admin)->post("/lessons/{$this->script->id}/video");
        $video = LessonVideo::firstWhere('kind', 'lesson');
        $this->post("/videos/{$video->id}/submit")->assertSessionHasNoErrors();

        $expert = User::factory()->expert(['Physics'])->create();
        $at = $video->plan[2]['start'] + 0.5;
        $this->actingAs($expert)->post("/videos/{$video->id}/notes", ['at' => $at, 'note' => 'Arrow should point at F'])->assertSessionHasNoErrors();
        $this->assertSame('scene-1', $video->notes()->sole()->segment_key);

        $this->post("/videos/{$video->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('video');
        $message = session('errors')->first('video');
        $this->assertStringContainsString('sample voice', $message);
        $this->assertStringContainsString('notes are still open', $message);

        $this->post("/videos/{$video->id}/decision", ['decision' => 'changes'])->assertSessionHasNoErrors();
        $this->assertSame('changes_requested', $video->fresh()->status);

        // HQ fixes the scene and rebuilds with a real voice: the note on that scene is resolved automatically
        $this->connectVoiceAndPresenter();
        $scene = LessonScene::where('scene_index', 1)->sole();
        $scene->update(['doc' => array_merge($scene->doc, ['duration' => 4])]);
        $this->actingAs($this->admin)->post("/lessons/{$this->script->id}/video");
        $this->assertNotNull($video->notes()->sole()->resolved_at);
        $this->post("/videos/{$video->id}/submit");
        $this->actingAs($expert)->post("/videos/{$video->id}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $video->fresh()->status);

        $this->actingAs(User::factory()->expert(['Biology'])->create())->get("/videos/{$video->id}")->assertForbidden();
    }

    /** Sprint 27: HeyGen is gone; a Sarvam build is costed at Sarvam's published price per model. */
    public function test_heygen_routes_are_gone_and_sarvam_builds_are_costed_per_model(): void
    {
        $this->assertContains($this->actingAs($this->admin)->post('/hq/media/avatar', ['api_key' => 'h'])->status(), [404, 405]);
        Integration::create(['kind' => 'voice', 'provider' => 'sarvam', 'credentials' => ['api_key' => 's'], 'settings' => ['voice' => 'shubh', 'model' => 'bulbul:v4-flash', 'rate' => 0.95], 'is_active' => true]);
        $this->post("/lessons/{$this->script->id}/video");
        $usage = UsageEvent::query()->where('category', 'voice')->sole();
        $this->assertSame('sarvam:bulbul:v4-flash', $usage->provider);
        $this->assertEqualsWithDelta($usage->quantity / 1e6 * 2000, app(Rates::class)->rupees('voice', $usage->provider, 'characters', $usage->quantity), 0.001);
    }
}
