<?php

namespace Tests\Feature\Content;

use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\LessonScene;
use App\Models\Subject;
use App\Models\Unit;
use App\Services\Media\SceneValidator;
use Database\Seeders\DemoPracticeSeeder;
use Database\Seeders\DemoVideoSetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 20 walkthrough: each demo chunk has its own kind of scene, and every scene passes the validator. */
class DemoVideoSetTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_chunk_has_valid_scenes_of_its_own_kind(): void
    {
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $physics = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        Unit::create(['subject_id' => $physics->id, 'label' => 'Unit 9', 'title' => 'Ray optics and optical instruments', 'position' => 9]);
        (new DemoPracticeSeeder)->run();
        (new DemoVideoSetSeeder)->run();
        $items = ContentItem::query()->where('body->sample', true)->whereNotNull('body->chunk')->get()->keyBy(fn ($i) => $i->body['chunk']);
        $this->assertEqualsCanonicalizing(['concept', 'examiner', 'solve', 'tricks', 'traps', 'recap'], $items->keys()->all());
        foreach (LessonScene::all() as $scene) {
            $this->assertSame([], app(SceneValidator::class)->validate($scene->doc), "scene {$scene->id}");
        }
        $kinds = fn (string $chunk) => LessonScene::query()->where('content_item_id', $items[$chunk]->id)->get()->flatMap(fn ($s) => array_column($s->doc['objects'], 'kind'))->unique()->values()->all();
        $this->assertContains('rays', $kinds('concept'));
        $this->assertContains('graph', $kinds('concept'));
        $this->assertSame(['slide'], $kinds('examiner'));
        $this->assertEqualsCanonicalizing(['slide', 'board'], $kinds('solve'));
    }
}
