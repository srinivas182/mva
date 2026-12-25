<?php

namespace Database\Seeders;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\LessonScene;
use App\Models\Pattern;
use App\Models\Topic;
use Illuminate\Database\Seeder;

/**
 * Sprint 20 (walkthrough, Srini 25 Dec 2026): a demo video set where every chunk looks like what it is.
 * Concept teaches the idea with a 3D ray scene, a moving graph and the equation; the examiner's view
 * is a slide of how the paper asks it; solve-with-me puts a question on the board and works it; tricks,
 * traps and the recap each have their own scenes. All marked as demo content.
 */
class DemoVideoSetSeeder extends Seeder
{
    public function run(): void
    {
        $topic = Topic::query()->where('title', 'Image formation by a convex lens')->first();
        if (! $topic) {
            $this->command?->warn('Run DemoPracticeSeeder first.');

            return;
        }
        ContentItem::query()->where('topic_id', $topic->id)->where('type', ContentType::LessonScript)->where('body->sample', true)->each(function (ContentItem $i) {
            LessonScene::query()->where('content_item_id', $i->id)->delete();
            $i->delete();
        });
        $pattern = Pattern::query()->where('topic_id', $topic->id)->where('code', 'image_position')->value('id');

        foreach ($this->chunks() as $chunk => [$title, $scenes]) {
            $item = ContentItem::create([
                'topic_group_id' => $topic->topic_group_id, 'topic_id' => $topic->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved,
                'body' => ['sample' => true, 'chunk' => $chunk, 'title' => $title, 'pattern_id' => $chunk === 'solve' ? $pattern : null,
                    'scenes' => array_map(fn ($s, $i) => ['order' => $i + 1, 'narration' => $s[0], 'visual' => $s[1], 'checkpoint_question' => $s[3] ?? null], $scenes, array_keys($scenes))],
            ]);
            foreach ($scenes as $i => $s) {
                LessonScene::create(['content_item_id' => $item->id, 'scene_index' => $i, 'doc' => $this->doc($s[2], $s[4] ?? 12), 'duration' => $s[4] ?? 12, 'status' => 'approved']);
            }
        }
        $this->command?->info('Demo video set ready: concept, examiner, solve, tricks, traps, recap.');
    }

    private function doc(array $objects, float $duration): array
    {
        return ['version' => 1, 'duration' => $duration, 'background' => '#0B2F3A', 'camera' => 'front', 'objects' => $objects, 'events' => []];
    }

    private function slide(string $title, array $bullets, array $pos = [0, 0.6, 0], float $width = 5.6): array
    {
        return ['id' => 'slide', 'kind' => 'slide', 'title' => $title, 'width' => $width, 'position' => $pos,
            'bullets' => array_map(fn ($b, $i) => ['t' => 0.8 + $i * 2.2, 'text' => $b], $bullets, array_keys($bullets))];
    }

    private function board(string $title, array $steps, array $pos = [0, 0.8, 0], float $width = 4.4): array
    {
        return ['id' => 'board', 'kind' => 'board', 'title' => $title, 'width' => $width, 'position' => $pos,
            'steps' => array_map(fn ($b, $i) => array_filter(['t' => 0.8 + $i * 2, 'text' => $b, 'math' => (bool) preg_match('/\\\\|\\^|_/', $b) ?: null, 'highlight' => $i === count($steps) - 1 ? true : null]), $steps, array_keys($steps))];
    }

    private function chunks(): array
    {
        $rays = fn (float $u) => ['id' => 'rays', 'kind' => 'rays', 'optic' => 'convex_lens', 'focalLength' => 10, 'objectDistance' => $u, 'objectHeight' => 3, 'position' => [0, -0.2, 0]];

        return [
            'concept' => ['How a convex lens makes an image', [
                ['A convex lens bends every ray towards its principal axis. Two rays are enough to find the image: one parallel to the axis, one through the centre.',
                    '3D rays through a convex lens', [$rays(30)], 'Where does the parallel ray go after the lens?', 14],
                ['Move the object closer and watch the image move away and grow. At 2F the image is at 2F, the same size.',
                    'Graph of image distance against object distance', [[
                        'id' => 'graph', 'kind' => 'graph', 'position' => [0, 0.4, 0], 'width' => 4.6, 'height' => 2.8, 'x' => [12, 40], 'y' => [0, 60],
                        'expr' => '10*x/(x-10)', 'xLabel' => 'object distance (cm)', 'yLabel' => 'image distance (cm)', 'points' => [['x' => 20, 'y' => 20, 'label' => '2F']],
                    ]], 'If the object is at 15 cm, is the image nearer or farther than 2F?', 14],
                ['All of this is one equation. Measure every distance from the lens: against the light it is negative.',
                    'The lens formula', [['id' => 'eq', 'kind' => 'equation', 'position' => [0, 1.0, 0], 'tex' => '\\frac{1}{v} - \\frac{1}{u} = \\frac{1}{f}', 'size' => 0.55],
                        $this->slide('Sign convention', ['Real object: u is negative', 'Convex lens: f is positive', 'Real image: v is positive'], [0, -0.6, 0], 4.2)], null, 12],
            ]],
            'examiner' => ['How NEET asks this', [
                ['The paper setter asks this topic in four ways. The first one comes almost every year.',
                    'Slide: what gets asked', [$this->slide('What NEET asks on lenses', ['Where the image forms (most years)', 'Real or virtual, bigger or smaller', 'Power of one or two lenses', 'Twist: object inside F'])], null, 12],
                ['Marks are lost in the first ten seconds, when the sign of u is forgotten. Read the question, write the signs, then solve.',
                    'Slide: where marks are lost', [$this->slide('Where marks are lost', ['u written as +30 instead of −30', 'f in cm used in P = 1/f', 'Mirror formula used for a lens'])], null, 10],
            ]],
            'solve' => ['Solve with me: where the image forms', [
                ['Here is a typical question. Before I solve it, write down what is given, with signs.',
                    'Question on a slide', [$this->slide('Question', ['A convex lens has f = 10 cm.', 'An object is 30 cm in front of it.', 'Where is the image?'])], 'What are u and f, with signs?', 10],
                ['Now the working, one line at a time. Say each step before it appears.',
                    'Board with the working', [$this->board('Solve with me', ['f = +10 cm, u = -30 cm', '\\frac{1}{v} = \\frac{1}{f} + \\frac{1}{u}', '\\frac{1}{v} = \\frac{1}{10} - \\frac{1}{30} = \\frac{1}{15}', 'v = +15 cm: real, on the other side'])], null, 12],
            ]],
            'tricks' => ['Tricks for thin lenses', [
                ['A quick check: for a convex lens with a real object beyond F, v is always positive. If you get a negative v, look for a sign slip.',
                    'Slide of checks', [$this->slide('Two-second checks', ['Object beyond 2F → image between F and 2F', 'Object at 2F → image at 2F, same size', 'Object inside F → virtual, upright, bigger'])], null, 12],
            ]],
            'traps' => ['Traps in thin lenses', [
                ['Watch this student. They wrote u as plus thirty. The answer looks neat, but it is wrong.',
                    'Board: the trap', [$this->board('The trap', ['u = +30 cm (wrong sign)', '\\frac{1}{v} = \\frac{1}{10} + \\frac{1}{30} = \\frac{4}{30}', 'v = 7.5 cm  ✗'])], 'What should u have been?', 10],
                ['The fix: measure from the lens. The object is against the light, so u is minus thirty, and v comes out at plus fifteen.',
                    'Board: the fix', [$this->board('The fix', ['u = -30 cm', '\\frac{1}{v} = \\frac{1}{10} - \\frac{1}{30}', 'v = +15 cm  ✓'])], null, 10],
            ]],
            'recap' => ['60-second recap: thin lenses', [
                ['In one minute: the formula, the signs, and the one trap.',
                    'Recap slide', [$this->slide('Recap', ['1/v − 1/u = 1/f', 'Real object: u negative; convex lens: f positive', 'm = v/u: negative means real and inverted', 'Trap: the sign of u'])], null, 12],
            ]],
        ];
    }
}
