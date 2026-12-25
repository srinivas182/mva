<?php

namespace Database\Seeders;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\LessonScene;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * DEMO CONTENT, for building and testing the app only (decision 13 Dec 2026): one lesson on how
 * a convex lens forms an image, marked as sample so the app labels it "Demo lesson". Real
 * lessons are produced and expert-approved after deployment.
 *
 *   php artisan db:seed --class=DemoLessonSeeder
 */
class DemoLessonSeeder extends Seeder
{
    public function run(): void
    {
        $exam = Exam::query()->where('code', 'neet-ug')->first();
        $unit = $exam ? Unit::query()->whereHas('subject', fn ($q) => $q->where('exam_id', $exam->id)->where('name', 'Physics'))
            ->where('title', 'like', '%optic%')->first() : null;
        if (! $unit) {
            $this->command?->warn('No NEET Physics optics chapter found; import the syllabus first.');

            return;
        }
        $topic = Topic::query()->firstOrCreate(['unit_id' => $unit->id, 'title' => 'Image formation by a convex lens'], ['position' => 99]);
        $group = TopicGroup::query()->firstOrCreate(['subject' => 'Physics', 'title' => 'Image formation by a convex lens']);
        $scenes = [
            ['order' => 1, 'narration' => 'Welcome! A convex lens is thicker in the middle. It bends every ray of light towards one point on the other side: the focus, f.', 'checkpoint_question' => null],
            ['order' => 2, 'narration' => 'Put an object at twice the focal length, 2f. Watch the two rays: one goes parallel, then through f; one goes straight through the centre. Where they meet, the image forms, at 2f on the other side, upside down and the same size.', 'checkpoint_question' => 'What happens to the image if you move the object further away?'],
            ['order' => 3, 'narration' => 'Remember the trick examiners love: the sign of u. The object is on the left, so u is negative. Write it down every single time.'],
        ];
        $lesson = ContentItem::query()->updateOrCreate(
            ['topic_id' => $topic->id, 'type' => ContentType::LessonScript],
            ['topic_group_id' => $group->id, 'status' => ReviewStatus::Approved, 'body' => ['title' => 'How a convex lens makes an image', 'sample' => true, 'scenes' => $scenes]],
        );
        $rays = fn (int $d) => ['id' => 'lens', 'kind' => 'rays', 'name' => 'Convex lens', 'optic' => 'convex_lens', 'focalLength' => 10, 'objectDistance' => $d, 'objectHeight' => 3, 'position' => [0, 0.2, 0]];
        $docs = [
            0 => ['version' => 1, 'duration' => 10, 'background' => '#0B2F3A', 'camera' => 'front', 'objects' => [
                $rays(30),
                ['id' => 'f', 'kind' => 'text', 'text' => 'f = focal length', 'position' => [0, 2.4, 0], 'size' => 0.35],
            ], 'events' => [['t' => 0, 'action' => 'hide', 'target' => 'f'], ['t' => 3, 'action' => 'show', 'target' => 'f', 'duration' => 1], ['t' => 5, 'action' => 'camera', 'preset' => 'three_quarter', 'duration' => 3]]],
            1 => ['version' => 1, 'duration' => 14, 'background' => '#0B2F3A', 'camera' => 'front', 'objects' => [
                $rays(20),
                ['id' => 'formula', 'kind' => 'text', 'text' => '1/v − 1/u = 1/f', 'position' => [0, 2.4, 0], 'size' => 0.4],
            ], 'events' => [['t' => 0, 'action' => 'hide', 'target' => 'formula'], ['t' => 8, 'action' => 'show', 'target' => 'formula', 'duration' => 1], ['t' => 9, 'action' => 'highlight', 'target' => 'formula', 'color' => '#F2B233']]],
        ];
        foreach ($docs as $i => $doc) {
            LessonScene::query()->updateOrCreate(['content_item_id' => $lesson->id, 'scene_index' => $i], ['doc' => $doc, 'duration' => $doc['duration'], 'status' => 'approved', 'drafted_by' => 'hq']);
        }
        $this->command?->info("Demo lesson {$lesson->id} ready in {$unit->title}.");
    }
}
