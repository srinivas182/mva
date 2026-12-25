<?php

namespace Database\Seeders;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\Pattern;
use App\Models\Question;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * DEMO CONTENT, for building and testing practice only (decision 13 Dec 2026): 24 questions on
 * image formation by a convex lens (L1–L5, six question types, every answer format), flashcards,
 * traps and an examiner card. Questions are marked source "demo" and the app labels them
 * "Demo question". Real questions are generated and expert-approved after deployment.
 *
 *   php artisan db:seed --class=DemoPracticeSeeder
 */
class DemoPracticeSeeder extends Seeder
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
        $group = TopicGroup::query()->firstOrCreate(['subject' => 'Physics', 'title' => 'Image formation by a convex lens']);
        $topic = Topic::query()->firstOrCreate(['unit_id' => $unit->id, 'title' => 'Image formation by a convex lens'], ['position' => 99]);
        if (! $topic->topic_group_id) {
            $topic->update(['topic_group_id' => $group->id]);
        }

        $patterns = [];
        foreach ([
            ['image_position', 'Find where the image forms', 'Use the lens formula to find v.', true, 9],
            ['image_nature', 'Nature of the image', 'Real or virtual, upright or inverted, bigger or smaller.', true, 7],
            ['magnification', 'Magnification and image size', 'm = v/u, with signs.', true, 6],
            ['lens_power', 'Power of a lens', 'P = 1/f, with f in metres.', true, 4],
            ['lens_combination', 'Lenses together', 'Lenses in contact or apart.', true, 3],
            ['moving_object', 'When the object moves', 'How the image moves and changes.', false, 0],
        ] as [$code, $name, $description, $past, $times]) {
            $patterns[$code] = Pattern::query()->updateOrCreate(['topic_id' => $topic->id, 'code' => $code], [
                'name' => $name, 'description' => $description, 'seen_in_past_papers' => $past, 'past_frequency' => $times, 'source' => 'demo',
            ])->id;
        }

        Question::query()->where('topic_id', $topic->id)->where('source', 'demo')->delete();
        foreach ($this->questions() as $q) {
            $options = [];
            foreach ($q['options'] ?? [] as $label => [$text, $why]) {
                $options[] = ['label' => $label, 'text' => $text, 'is_correct' => $why === true, 'why_tempting' => $why === true ? null : $why];
            }
            Question::query()->create([
                'topic_id' => $topic->id, 'pattern_id' => $patterns[$q['pattern']], 'level' => $q['level'], 'answer_type' => $q['type'],
                'stem' => $q['stem'], 'options' => $options ?: null, 'numerical_answer' => $q['value'] ?? null, 'tolerance' => isset($q['value']) ? 0.1 : null,
                'hints' => $q['hints'], 'solution_steps' => $q['solution'], 'concept' => $q['concept'], 'estimated_seconds' => 30 + $q['level'] * 30,
                'status' => ReviewStatus::Approved, 'source' => 'demo',
                // Sprint 18D: a problem scene on lens-position questions ("see it" before solving).
                'scene' => isset($q['scene']) ? self::raysScene(...$q['scene']) : null,
            ]);
        }

        $items = [
            ContentType::Flashcards->value => ['sample' => true, 'cards' => [
                ['front' => 'Lens formula', 'back' => '1/v − 1/u = 1/f (u is negative for a real object)'],
                ['front' => 'Magnification of a lens', 'back' => 'm = v/u. Negative m: inverted and real. Positive m: upright and virtual.'],
                ['front' => 'Power of a lens', 'back' => 'P = 1/f with f in metres. Unit: dioptre (D). Convex: positive.'],
                ['front' => 'Object at 2f of a convex lens', 'back' => 'Image at 2f on the other side: real, inverted, same size.'],
                ['front' => 'Object inside f of a convex lens', 'back' => 'Image is virtual, upright and magnified, on the same side (a magnifying glass).'],
                ['front' => 'Lenses in contact', 'back' => 'Powers add: P = P1 + P2.'],
                ['front' => 'Least distance between an object and its real image (convex lens)', 'back' => '4f, when the object is at 2f.'],
                ['front' => 'Half of a lens covered', 'back' => 'The full image still forms, only dimmer.'],
            ]],
            ContentType::Traps->value => ['sample' => true, 'items' => [
                ['trap' => 'Taking u as positive', 'why_students_fall' => 'Distances feel positive, so the minus sign is dropped.', 'how_to_avoid' => 'Write u = −(distance) before you touch the formula, every time.'],
                ['trap' => 'Using centimetres in P = 1/f', 'why_students_fall' => 'The question gives f in cm.', 'how_to_avoid' => 'Change f to metres first: 25 cm is 0.25 m, so P = 4 D.'],
                ['trap' => 'Thinking half a lens gives half an image', 'why_students_fall' => 'It sounds natural.', 'how_to_avoid' => 'Every part of a lens forms the whole image; covering part only makes it dimmer.'],
            ]],
            ContentType::ExaminerCard->value => ['sample' => true,
                'what_gets_asked' => ['Find v or f with the lens formula, often with a twist in the signs.', 'Nature and size of the image for an object at a given place.', 'Power of lenses in contact.'],
                'common_traps' => ['The sign of u', 'cm instead of m in P = 1/f', 'Half-covered lens'],
                'time_savers' => ['Object at 2f means image at 2f: no working needed.', 'For lenses in contact, add powers, not focal lengths.'],
            ],
        ];
        foreach ($items as $type => $body) {
            ContentItem::query()->updateOrCreate(['topic_id' => $topic->id, 'type' => $type], ['topic_group_id' => $group->id, 'status' => ReviewStatus::Approved, 'body' => $body]);
        }

        $this->command?->info('Demo practice ready in '.$unit->title.': '.count($this->questions()).' questions.');
    }

    /** Lens formula with the usual sign convention: u negative for a real object, f positive for a convex lens. */
    private function questions(): array
    {
        return [
            // L1
            ['level' => 1, 'pattern' => 'image_nature', 'type' => 'single', 'stem' => 'A convex lens is also called a:',
                'options' => ['A' => ['converging lens', true], 'B' => ['diverging lens', 'A diverging lens spreads rays out: that is a concave lens.'], 'C' => ['concave mirror', 'A mirror reflects light; a lens bends (refracts) it.'], 'D' => ['plane lens', 'A plane sheet of glass does not bring rays together.']],
                'hints' => ['Think about what it does to parallel rays.', 'It brings them together at the focus.'], 'solution' => ['A convex lens bends parallel rays so they meet at the focus.', 'Bringing rays together is converging, so it is a converging lens.'], 'concept' => 'Convex lens = converging lens'],
            ['level' => 1, 'pattern' => 'lens_power', 'type' => 'single', 'stem' => 'What is the power of a convex lens of focal length 50 cm?',
                'options' => ['A' => ['+2 D', true], 'B' => ['+0.02 D', 'This uses f in centimetres: 1/50. Power needs f in metres.'], 'C' => ['+50 D', 'Power is 1/f, not f.'], 'D' => ['−2 D', 'A convex lens has positive power.']],
                'hints' => ['Power is 1/f.', 'Write f in metres first: 50 cm = 0.5 m.'], 'solution' => ['f = 50 cm = 0.5 m.', 'P = 1/f = 1/0.5 = +2 D.'], 'concept' => 'P = 1/f (f in metres)'],
            ['level' => 1, 'pattern' => 'image_nature', 'type' => 'single', 'stem' => 'An object is placed at 2f in front of a convex lens. The image is:',
                'options' => ['A' => ['at 2f, real, inverted, same size', true], 'B' => ['at f, real and very small', 'That happens when the object is very far away.'], 'C' => ['beyond 2f, real and magnified', 'That happens when the object is between f and 2f.'], 'D' => ['virtual, upright and magnified', 'That happens only when the object is inside f.']],
                'hints' => ['Try the lens formula with u = −2f.', '1/v = 1/f − 1/(2f).'], 'solution' => ['1/v = 1/f + 1/u = 1/f − 1/(2f) = 1/(2f), so v = 2f.', 'm = v/u = 2f/(−2f) = −1: inverted, same size, and real.'], 'concept' => 'Object at 2f → image at 2f'],
            // L2
            ['level' => 2, 'pattern' => 'image_position', 'type' => 'numerical', 'stem' => 'A convex lens has focal length 10 cm. An object is 30 cm in front of it. How far from the lens is the image, in cm?', 'value' => 15, 'scene' => [10, 30],
                'hints' => ['u = −30 cm, f = +10 cm.', '1/v = 1/f + 1/u.'], 'solution' => ['1/v = 1/10 + 1/(−30) = 3/30 − 1/30 = 2/30.', 'v = 15 cm, on the other side of the lens.'], 'concept' => 'Lens formula'],
            ['level' => 2, 'pattern' => 'magnification', 'type' => 'single', 'stem' => 'For the same lens (f = 10 cm, object at 30 cm, image at 15 cm), the magnification is:',
                'options' => ['A' => ['−0.5', true], 'B' => ['+0.5', 'The sign of u was dropped. A real image from a lens is inverted, so m is negative.'], 'C' => ['−2', 'This is u/v. Magnification is v/u.'], 'D' => ['+2', 'This is u/v with the sign dropped.']],
                'hints' => ['m = v/u.', 'Keep the sign of u: u = −30 cm.'], 'solution' => ['m = v/u = 15/(−30) = −0.5.', 'The image is inverted and half the size.'], 'concept' => 'm = v/u'],
            ['level' => 2, 'pattern' => 'lens_power', 'type' => 'single', 'stem' => 'A lens has power −2.5 D. It is a:',
                'options' => ['A' => ['concave lens of focal length 40 cm', true], 'B' => ['convex lens of focal length 40 cm', 'Negative power means a diverging (concave) lens.'], 'C' => ['concave lens of focal length 25 cm', '1/2.5 is 0.4 m, which is 40 cm, not 25 cm.'], 'D' => ['convex lens of focal length 2.5 m', 'f is 1/P, not P.']],
                'hints' => ['The sign tells you the kind of lens.', 'f = 1/P in metres.'], 'solution' => ['Negative power: a concave lens.', 'f = 1/(−2.5) = −0.4 m = −40 cm.'], 'concept' => 'Sign of power'],
            ['level' => 2, 'pattern' => 'image_nature', 'type' => 'multiple', 'stem' => 'An object is placed between f and 2f in front of a convex lens. Which of these are true? (Choose all that apply.)',
                'options' => ['A' => ['The image is real', true], 'B' => ['The image is inverted', true], 'C' => ['The image is magnified', true], 'D' => ['The image forms between f and 2f', 'The image forms beyond 2f on the other side.']],
                'hints' => ['Picture the ray diagram: the object is closer than 2f.', 'Closer object → image further away and bigger.'], 'solution' => ['Between f and 2f, the rays meet beyond 2f on the other side.', 'So the image is real, inverted and bigger than the object.'], 'concept' => 'Object between f and 2f'],
            // L3
            ['level' => 3, 'pattern' => 'image_position', 'type' => 'numerical', 'stem' => 'A convex lens has focal length 20 cm. An object is 10 cm in front of it. Find the image distance v in cm (with its sign).', 'value' => -20,
                'hints' => ['The object is inside f: expect a virtual image.', '1/v = 1/20 + 1/(−10).'], 'solution' => ['1/v = 1/20 − 1/10 = −1/20.', 'v = −20 cm: virtual, on the same side as the object.'], 'concept' => 'Object inside f'],
            ['level' => 3, 'pattern' => 'magnification', 'type' => 'single', 'stem' => 'A convex lens forms a real image three times the size of the object on a screen 80 cm from the object. Its focal length is:',
                'options' => ['A' => ['15 cm', true], 'B' => ['20 cm', 'That is the object distance, not f.'], 'C' => ['60 cm', 'That is the image distance, not f.'], 'D' => ['30 cm', 'A sign slip: 1/60 − 1/20 with u taken as positive.']],
                'hints' => ['u + v = 80 and v = 3u (in size).', 'So u = 20 cm and v = 60 cm; now use the lens formula.'], 'solution' => ['|u| + |v| = 80 and |v| = 3|u|, so |u| = 20 cm and v = 60 cm.', '1/f = 1/60 − 1/(−20) = 1/60 + 3/60 = 4/60.', 'f = 15 cm.'], 'concept' => 'Lens formula with magnification'],
            ['level' => 3, 'pattern' => 'moving_object', 'type' => 'single', 'stem' => 'An object moves from 3f towards 2f in front of a convex lens. The image:',
                'options' => ['A' => ['moves away from the lens and gets bigger', true], 'B' => ['moves towards the lens and gets smaller', 'This is the opposite: a closer object gives a farther, bigger image.'], 'C' => ['stays where it is', 'v changes whenever u changes.'], 'D' => ['becomes virtual', 'The image becomes virtual only when the object is inside f.']],
                'hints' => ['At 3f the image is between f and 2f; at 2f it is at 2f.', 'Compare the image sizes at the two places.'], 'solution' => ['Object at 3f: image between f and 2f, smaller.', 'Object at 2f: image at 2f, same size.', 'So the image moves away from the lens and grows.'], 'concept' => 'Object and image move the same way'],
            ['level' => 3, 'pattern' => 'lens_combination', 'type' => 'integer', 'stem' => 'Two thin lenses of power +3 D and −1 D are placed in contact. What is the focal length of the pair, in cm?', 'value' => 50,
                'hints' => ['Powers in contact add.', 'P = +2 D; f = 1/P in metres.'], 'solution' => ['P = 3 + (−1) = +2 D.', 'f = 1/2 m = 50 cm.'], 'concept' => 'Lenses in contact'],
            // L4
            ['level' => 4, 'pattern' => 'moving_object', 'type' => 'numerical', 'stem' => 'A convex lens has focal length 10 cm. An object moves from 30 cm to 20 cm in front of it. How far does the image move, in cm?', 'value' => 5,
                'hints' => ['Find v for both places.', 'v = 15 cm at the start; work out v for 20 cm.'], 'solution' => ['At 30 cm: 1/v = 1/10 − 1/30, so v = 15 cm.', 'At 20 cm: 1/v = 1/10 − 1/20, so v = 20 cm.', 'The image moves 5 cm away from the lens.'], 'concept' => 'Image movement'],
            ['level' => 4, 'pattern' => 'lens_combination', 'type' => 'single', 'stem' => 'A convex lens of focal length 20 cm is placed in contact with a concave lens of focal length 20 cm. The pair acts as:',
                'options' => ['A' => ['a plane sheet of glass (power zero)', true], 'B' => ['a converging lens of focal length 10 cm', 'Focal lengths do not add directly; powers do, and +5 − 5 = 0.'], 'C' => ['a diverging lens of focal length 40 cm', 'The powers cancel exactly; nothing is left to diverge.'], 'D' => ['a converging lens of focal length 40 cm', 'Adding focal lengths is the trap; add powers.']],
                'hints' => ['Change each focal length to power.', '+5 D and −5 D.'], 'solution' => ['P1 = 1/0.2 = +5 D, P2 = 1/(−0.2) = −5 D.', 'P = 0, so the pair does not bend light: like a sheet of glass.'], 'concept' => 'Powers add'],
            ['level' => 4, 'pattern' => 'image_nature', 'type' => 'single', 'stem' => 'The lower half of a convex lens is covered with black paper. The image of an object now:',
                'options' => ['A' => ['is complete but dimmer', true], 'B' => ['shows only the upper half of the object', 'Every part of the lens forms the whole image.'], 'C' => ['disappears', 'The upper half still refracts light and forms the image.'], 'D' => ['forms twice', 'One lens forms one image.']],
                'hints' => ['Which rays from the top of the object can still pass?', 'Each part of a lens forms the whole image.'], 'solution' => ['Rays from every point of the object still pass through the upper half.', 'So the full image forms, with less light: dimmer.'], 'concept' => 'Partly covered lens'],
            ['level' => 4, 'pattern' => 'magnification', 'type' => 'multiple', 'stem' => 'A convex lens forms a virtual image. Which of these are true? (Choose all that apply.)',
                'options' => ['A' => ['The object is inside the focal length', true], 'B' => ['The magnification is positive and more than 1', true], 'C' => ['The image is inverted', 'A virtual image from a convex lens is upright.'], 'D' => ['The image can be caught on a screen', 'Virtual images cannot be caught on a screen.']],
                'hints' => ['When does a convex lens give a virtual image?', 'Think of a magnifying glass.'], 'solution' => ['Virtual images form only when the object is inside f.', 'They are upright (m positive) and magnified (m > 1), and cannot be caught on a screen.'], 'concept' => 'Virtual image of a convex lens'],
            // More single-answer questions, so a NEET chapter test (single answers only) can be built from the demo.
            ['level' => 2, 'pattern' => 'image_position', 'type' => 'single', 'stem' => 'A convex lens has focal length 15 cm. An object is 30 cm in front of it. Where is the image?',
                'options' => ['A' => ['30 cm on the other side', true], 'B' => ['15 cm on the other side', 'The image is at f only when the object is very far away.'], 'C' => ['10 cm on the other side', 'This adds 1/15 and 1/30: the sign of u was dropped.'], 'D' => ['30 cm on the same side', 'An object outside f gives a real image on the other side.']],
                'hints' => ['u = −30 cm, f = +15 cm.', '1/v = 1/15 − 1/30.'], 'solution' => ['1/v = 1/f + 1/u = 1/15 − 1/30 = 1/30.', 'v = 30 cm on the other side: the object is at 2f, so the image is at 2f.'], 'concept' => 'Lens formula'],
            ['level' => 2, 'pattern' => 'lens_power', 'type' => 'single', 'stem' => 'What is the power of a concave lens of focal length 25 cm?',
                'options' => ['A' => ['−4 D', true], 'B' => ['+4 D', 'A concave lens has negative power.'], 'C' => ['−0.04 D', 'This uses f in centimetres; power needs metres.'], 'D' => ['−25 D', 'Power is 1/f, not f.']],
                'hints' => ['The sign comes from the kind of lens.', 'f = −0.25 m.'], 'solution' => ['f = −25 cm = −0.25 m for a concave lens.', 'P = 1/f = −4 D.'], 'concept' => 'P = 1/f (f in metres)'],
            ['level' => 3, 'pattern' => 'magnification', 'type' => 'single', 'stem' => 'A convex lens forms a real image twice the size of the object. The object is 15 cm from the lens. How far is the image?',
                'options' => ['A' => ['30 cm', true], 'B' => ['7.5 cm', 'The image is twice as far, not half as far.'], 'C' => ['15 cm', 'That would be the same size (m = −1).'], 'D' => ['45 cm', 'This adds u and v; the image distance alone is asked.']],
                'hints' => ['A real image from a lens is inverted: m = −2.', 'm = v/u, so v = −2 × u.'], 'solution' => ['m = v/u = −2 and u = −15 cm.', 'v = −2 × (−15) = 30 cm on the other side.'], 'concept' => 'm = v/u'],
            ['level' => 3, 'pattern' => 'image_nature', 'type' => 'single', 'stem' => 'An object is placed exactly at the focus of a convex lens. The image is:',
                'options' => ['A' => ['at infinity, real, inverted and very large', true], 'B' => ['at 2f, the same size', 'That happens when the object is at 2f.'], 'C' => ['at f on the other side', 'That happens when the object is very far away.'], 'D' => ['virtual and upright', 'That happens when the object is inside f, not at f.']],
                'hints' => ['Put u = −f into the lens formula.', '1/v = 1/f − 1/f = 0.'], 'solution' => ['1/v = 1/f + 1/u = 1/f − 1/f = 0, so v is infinite.', 'The rays leave parallel: the image forms at infinity, real, inverted and very large.'], 'concept' => 'Object at f'],
            ['level' => 4, 'pattern' => 'lens_combination', 'type' => 'single', 'stem' => 'A convex lens of focal length 20 cm is in contact with a concave lens of focal length 40 cm. The pair is a:',
                'options' => ['A' => ['converging lens of focal length 40 cm', true], 'B' => ['diverging lens of focal length 40 cm', 'The convex lens is the stronger one, so the pair converges.'], 'C' => ['converging lens of focal length 13.3 cm', 'This adds the powers as if both lenses converged: 5 + 2.5.'], 'D' => ['converging lens of focal length 60 cm', 'Focal lengths do not add; powers do.']],
                'hints' => ['Change each focal length to power.', '+5 D and −2.5 D.'], 'solution' => ['P1 = +5 D, P2 = −2.5 D, so P = +2.5 D.', 'f = 1/2.5 m = 40 cm, converging.'], 'concept' => 'Powers add'],
            ['level' => 4, 'pattern' => 'moving_object', 'type' => 'single', 'stem' => 'An object moves from 2f towards f in front of a convex lens. The image:',
                'options' => ['A' => ['moves from 2f out towards infinity and grows', true], 'B' => ['moves towards the lens and shrinks', 'This is the opposite: a closer object gives a farther, bigger image.'], 'C' => ['stays at 2f', 'v changes whenever u changes.'], 'D' => ['becomes virtual at once', 'The image becomes virtual only once the object is inside f.']],
                'hints' => ['Where is the image at 2f? And at f?', 'At 2f: image at 2f. At f: image at infinity.'], 'solution' => ['Object at 2f: image at 2f, same size.', 'Object at f: image at infinity.', 'So the image moves away and grows.'], 'concept' => 'Object and image move the same way'],
            // L5
            ['level' => 5, 'pattern' => 'lens_combination', 'type' => 'numerical', 'stem' => 'Two convex lenses, f1 = 10 cm and f2 = 20 cm, are 10 cm apart. An object is 30 cm in front of the first lens. How far from the second lens is the final image, in cm?', 'value' => 4,
                'hints' => ['First find the image made by lens 1.', 'That image (15 cm behind lens 1) lies 5 cm beyond lens 2: it is a virtual object for lens 2, u2 = +5 cm.'], 'solution' => ['Lens 1: 1/v1 = 1/10 − 1/30, so v1 = 15 cm.', 'That is 5 cm beyond lens 2, so for lens 2, u2 = +5 cm.', '1/v2 = 1/20 + 1/5 = 5/20, so v2 = 4 cm.'], 'concept' => 'Lenses apart: image of one is the object of the next'],
            ['level' => 5, 'pattern' => 'lens_power', 'type' => 'single', 'stem' => 'A glass convex lens (n = 1.5) has focal length 20 cm in air. What is its focal length in water (n = 4/3)?',
                'options' => ['A' => ['80 cm', true], 'B' => ['20 cm', 'f depends on the medium around the lens.'], 'C' => ['5 cm', 'The ratio was turned upside down: the lens gets weaker in water, not stronger.'], 'D' => ['26.7 cm', 'Multiplying by 4/3 is not the rule; use (n − 1) with the relative index.']],
                'hints' => ['1/f is proportional to (n_relative − 1).', 'In water, n_relative = 1.5 ÷ (4/3) = 1.125.'], 'solution' => ['In air: n − 1 = 0.5. In water: 1.125 − 1 = 0.125.', 'f_water / f_air = 0.5 / 0.125 = 4.', 'f_water = 80 cm.'], 'concept' => 'Lens maker formula in a medium'],
            ['level' => 5, 'pattern' => 'moving_object', 'type' => 'integer', 'stem' => 'A convex lens has focal length 10 cm. What is the least possible distance, in cm, between an object and its real image?', 'value' => 40,
                'hints' => ['The distance is |u| + v; find where it is smallest.', 'It happens when the object is at 2f.'], 'solution' => ['|u| + v is least when |u| = v = 2f.', 'Least distance = 4f = 40 cm.'], 'concept' => 'Least object–image distance = 4f'],
        ];
    }

    /** Sprint 18D: a model-free problem scene — rays through a lens, with the givens on a board. */
    public static function raysScene(float $f, float $u): array
    {
        return ['version' => 1, 'duration' => 10, 'background' => '#0B2F3A', 'camera' => 'front', 'objects' => [
            ['id' => 'rays', 'kind' => 'rays', 'optic' => 'convex_lens', 'focalLength' => $f, 'objectDistance' => $u, 'objectHeight' => 3, 'position' => [0, -0.4, 0], 'hideImage' => true],
            ['id' => 'given', 'kind' => 'board', 'title' => 'Given', 'width' => 2.4, 'position' => [-2.2, 1.7, -0.5], 'steps' => [
                ['t' => 0.5, 'text' => "f = +{$f} cm"], ['t' => 1.5, 'text' => "u = -{$u} cm"], ['t' => 2.5, 'text' => 'v = ?', 'highlight' => true],
            ]],
        ], 'events' => []];
    }
}
