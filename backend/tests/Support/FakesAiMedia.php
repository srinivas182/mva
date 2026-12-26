<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Fakes the Python AI service with responses shaped like the real ones.
 * Set $solveMatches to false to simulate the independent solve disagreeing with the key.
 */
trait FakesAiMedia
{
    protected bool $solveMatches = true;

    protected int $questionCounter = 0;

    /** When set, the patterns endpoint fails with this AI provider error. */
    protected ?string $patternsError = null;

    protected bool $readable = true;

    /** Sprint 14B: what the fake OMR reader returns for the next photo. */
    protected ?array $omrReply = null;

    /** Sprint 13: the contributor quality report says the question looks copied. */
    protected bool $assessCopied = false;

    protected bool $optimiserMissing = false;

    protected bool $rendererMissing = false;

    /** Calls the media fakes received, for assertions. */
    protected array $renderCalls = [];

    protected function inspection(int $triangles, int $texture, int $bytes): array
    {
        $violations = [];
        if ($triangles > 50000) {
            $violations[] = ['rule' => 'triangles', 'limit' => 50000, 'actual' => $triangles];
        }
        if ($texture > 1024) {
            $violations[] = ['rule' => 'texture', 'limit' => 1024, 'actual' => $texture];
        }
        if ($bytes > 3145728) {
            $violations[] = ['rule' => 'size', 'limit' => 3145728, 'actual' => $bytes];
        }

        return ['bytes' => $bytes, 'triangles' => $triangles, 'vertices' => $triangles * 3, 'textures' => [], 'max_texture' => $texture,
            'parts' => ['Lens', 'Principal axis'], 'size' => [1, 1, 1], 'violations' => $violations, 'publishable' => $violations === []];
    }

    protected function fakeAiMedia(): void
    {
        $base = rtrim((string) config('services.ai_media.url'), '/');
        Http::preventStrayRequests();
        Http::fake([
            "{$base}/v1/ai/status" => Http::response(['provider' => 'test-ai', 'offline' => false]),
            "{$base}/v1/syllabus/parse" => Http::response($this->sampleTree()),
            "{$base}/v1/generate/patterns" => fn () => $this->patternsError ? Http::response(['detail' => $this->patternsError], 502) : Http::response(['patterns' => [
                ['code' => 'lens-formula', 'name' => 'Lens formula numericals', 'description' => 'Find v, u or f', 'example_stem' => 'Find v', 'seen_in_past_papers' => true],
                ['code' => 'sign-convention', 'name' => 'Sign convention traps', 'description' => 'Signs of u, v, f', 'example_stem' => 'Which sign', 'seen_in_past_papers' => false],
            ]]),
            "{$base}/v1/generate/topic-pack" => Http::response([
                'notes_markdown' => '# Lenses\nA lens bends light.',
                'key_formulas' => ['1/v - 1/u = 1/f'],
                'flashcards' => [['front' => 'Power unit?', 'back' => 'Dioptre']],
                'tips' => ['Draw the ray diagram first.'],
                'traps' => [['trap' => 'Sign of u', 'why_students_fall' => 'Forget direction', 'how_to_avoid' => 'Measure from the lens']],
                'examiner_card' => ['what_gets_asked' => ['Image position'], 'common_traps' => [], 'time_savers' => []],
                'lesson_script' => [['order' => 1, 'narration' => 'Light enters a lens.', 'visual' => 'Convex lens', 'models_needed' => ['convex lens'], 'checkpoint_question' => null]],
            ]),
            // Sprint 24D: translation marks each text so tests can see it passed through (and drops "lost" lines).
            "{$base}/v1/translate" => function (Request $request) {
                $d = $request->data();
                $texts = collect($d['texts'])->reject(fn ($v) => str_contains($v, 'LOSE'))->map(fn ($v) => "[{$d['language']}] {$v}")->all();

                return Http::response(['language' => $d['language'], 'texts' => $texts, 'offline' => false]);
            },
            "{$base}/v1/glossary/draft" => Http::response(['terms' => [
                ['term_en' => 'Focal length', 'term_kn' => 'ನಾಭಿ ದೂರ', 'meaning_en' => 'Distance from the lens to its focus.', 'meaning_kn' => 'ಮಸೂರದಿಂದ ನಾಭಿಯವರೆಗಿನ ದೂರ.', 'example' => 'f = 10 cm'],
            ]]),
            "{$base}/v1/chapters/concept-map" => function (Request $request) {
                $ids = array_column($request->data()['topics'], 'id');

                return Http::response(['links' => [
                    ['source' => $ids[0], 'target' => $ids[1] ?? $ids[0], 'label' => 'needs the sign convention'],
                    ['source' => $ids[0], 'target' => 999999, 'label' => 'not in this chapter'],
                ]]);
            },
            "{$base}/v1/check/explain" => function (Request $request) {
                $good = str_contains(strtolower($request->data()['explanation']), 'formula');

                return Http::response($good
                    ? ['verdict' => 'got_it', 'got' => 'You named the lens formula.', 'missing' => null, 'nudge' => 'Try one more.']
                    : ['verdict' => 'not_yet', 'got' => 'Thanks for trying.', 'missing' => 'Name the rule you use first.', 'nudge' => 'Watch the steps again.']);
            },
            "{$base}/v1/lessons/chunk" => function (Request $request) {
                $d = $request->data();
                $what = $d['pattern']['name'] ?? $d['context']['topic'];

                return Http::response(['kind' => $d['kind'], 'title' => ucfirst($d['kind']).": {$what}", 'scenes' => [
                    ['order' => 1, 'narration' => "In this {$d['kind']} part we look at {$what}.", 'visual' => 'Board', 'models_needed' => [],
                        'board_steps' => ['f = +10 cm, u = -30 cm', '\\frac{1}{v} = \\frac{1}{f} + \\frac{1}{u}', 'v = +15 cm'], 'checkpoint_question' => $d['kind'] === 'recap' ? null : 'What is v?'],
                ]]);
            },
            "{$base}/v1/generate/questions" => function (Request $request) {
                $data = $request->data();
                $questions = [];
                for ($i = 0; $i < $data['count']; $i++) {
                    $n = ++$this->questionCounter;
                    $questions[] = [
                        'pattern_code' => $data['pattern']['code'], 'level' => $data['level'], 'answer_type' => 'single',
                        'stem' => "Question {$n}: an object is placed {$n} cm from a convex lens of focal length 10 cm; where is the image?",
                        'options' => [
                            ['label' => 'A', 'text' => "{$n}0 cm", 'is_correct' => true, 'why_tempting' => null],
                            ['label' => 'B', 'text' => "{$n}1 cm", 'is_correct' => false, 'why_tempting' => 'Sign slip'],
                            ['label' => 'C', 'text' => "{$n}2 cm", 'is_correct' => false, 'why_tempting' => 'Used mirror formula'],
                            ['label' => 'D', 'text' => "{$n}3 cm", 'is_correct' => false, 'why_tempting' => 'Inverted fraction'],
                        ],
                        'numerical_answer' => null, 'tolerance' => null, 'hints' => ['Use the lens formula.'],
                        'solution_steps' => ['1/v = 1/f + 1/u'], 'concept' => 'Lens formula', 'estimated_seconds' => 90,
                    ];
                }

                return Http::response(['questions' => $questions]);
            },
            "{$base}/v1/check/solve" => fn () => Http::response([
                'answer' => $this->solveMatches ? 'A' : 'B', 'expected' => 'A', 'matches_key' => $this->solveMatches, 'reasoning' => 'r',
            ]),
            "{$base}/v1/check/syllabus" => Http::response(['in_syllabus' => true, 'reason' => 'Lens formula is in Optics']),
            "{$base}/v1/check/readability" => fn () => Http::response(['words' => 20, 'sentences' => 2, 'avg_sentence_words' => 10,
                'flesch_reading_ease' => $this->readable ? 70 : 20, 'ok' => $this->readable, 'issues' => $this->readable ? [] : ['Hard to read']]),
            "{$base}/v1/voice/voices" => Http::response(['azure' => ['en-IN-NeerjaNeural'], 'google' => ['en-IN-Neural2-A']]),
            "{$base}/v1/voice/test" => fn (Request $r) => $r->data()['api_key'] === 'bad'
                ? Http::response(['detail' => 'Azure Speech error 401: check key and region'], 502)
                : Http::response(['provider' => $r->data()['provider'], 'voice' => $r->data()['voice'], 'mime' => 'audio/mpeg', 'audio_base64' => base64_encode('mp3'), 'bytes' => 3]),
            "{$base}/v1/avatar/test" => Http::response(['connected' => true, 'total' => 2, 'selected_found' => true, 'avatars' => [
                ['avatar_id' => 'av1', 'name' => 'Teacher', 'gender' => 'female', 'preview_image_url' => null],
            ]]),
            "{$base}/v1/generate/model-prompts" => fn (Request $r) => Http::response(['prompts' => array_map(fn ($m) => [
                'name' => $m['name'], 'prompt' => "Accurate 3D {$m['name']}", 'parts' => ['body'],
                'high_risk' => str_contains($m['name'], 'heart'),
            ], $r->data()['models'])]),
            "{$base}/v1/models/inspect" => fn () => Http::response($this->inspection(60000, 2048, 5_000_000)),
            "{$base}/v1/models/optimise" => fn () => $this->optimiserMissing
                ? Http::response(['detail' => 'not installed'], 503)
                : Http::response(['inspection' => $this->inspection(45000, 1024, 900_000), 'glb_base64' => base64_encode('glTF-optimised')]),
            "{$base}/v1/models/turntable" => fn () => $this->rendererMissing
                ? Http::response(['detail' => 'not installed'], 503)
                : Http::response(['front' => base64_encode('png-front'), 'side' => base64_encode('png-side'), 'top' => base64_encode('png-top'), 'three_quarter' => base64_encode('png-3q')]),
            "{$base}/v1/models/look-check" => Http::response(['verdict' => 'looks_right', 'notes' => 'Shape and parts match a convex lens.', 'issues' => []]),
            "{$base}/v1/generate/scene-draft" => function (Request $r) {
                $d = $r->data();
                $objects = [];
                $events = [];
                foreach ($d['models'] as $i => $m) {
                    $objects[] = ['id' => 'model-'.($i + 1), 'kind' => 'model', 'name' => $m['name'], 'modelId' => $m['id'], 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => 1];
                    $events[] = ['t' => 0.5, 'action' => 'show', 'target' => 'model-'.($i + 1)];
                }
                $objects[] = ['id' => 'rays-1', 'kind' => 'rays', 'optic' => 'convex_lens', 'focalLength' => 10, 'objectDistance' => 20, 'objectHeight' => 3, 'position' => [0, 0, 0.5]];

                return Http::response(['version' => 1, 'duration' => $d['duration'], 'background' => '#eef3f4', 'camera' => 'front', 'objects' => $objects,
                    'events' => [...$events, ['t' => 1, 'action' => 'camera', 'preset' => 'three_quarter']]]);
            },
            "{$base}/v1/media/status" => Http::response(['ffmpeg' => true, 'renderer' => true]),
            "{$base}/v1/media/narrate" => function (Request $r) {
                $d = $r->data();
                $lines = [];
                foreach ($d['lines'] as $i => $text) {
                    $path = $d['out_dir'].'/line-'.($i + 1).'.mp3';
                    Storage::disk('media')->put($path, 'mp3');
                    $lines[] = ['text' => $text, 'path' => $path, 'duration' => 2.0, 'characters' => $d['voice']['provider'] === 'offline' ? 0 : mb_strlen($text)];
                }
                $this->renderCalls['narrate'] = ($this->renderCalls['narrate'] ?? 0) + 1;
                $this->renderCalls['voices'][] = $d['voice']['language'] ?? 'en-IN'; // Sprint 24E

                return Http::response(['lines' => $lines, 'offline' => $d['voice']['provider'] === 'offline', 'characters' => array_sum(array_column($lines, 'characters'))]);
            },
            "{$base}/v1/media/render-scene" => function (Request $r) {
                $d = $r->data();
                Storage::disk('media')->put($d['out_path'], 'mp4');
                $this->renderCalls['render'][] = $d;
                $end = collect($d['audio'])->map(fn ($a) => $a['start'] + 2.0)->max() ?? 0;

                return Http::response(['path' => $d['out_path'], 'duration' => max($d['doc']['duration'], $end + 0.6), 'frames' => 10, 'render_seconds' => 12.5]);
            },
            "{$base}/v1/media/avatar/start" => Http::response(['video_id' => 'hg-1']),
            "{$base}/v1/media/avatar/status" => Http::response(['status' => 'completed', 'url' => 'https://heygen.test/hg-1.mp4', 'duration' => 5.0]),
            "{$base}/v1/media/fetch-clip" => function (Request $r) {
                Storage::disk('media')->put($r->data()['out_path'], 'mp4');
                $this->renderCalls['avatar'] = ($this->renderCalls['avatar'] ?? 0) + 1;

                return Http::response(['path' => $r->data()['out_path'], 'duration' => 5.0, 'frames' => 0, 'render_seconds' => 3]);
            },
            "{$base}/v1/media/assemble" => function (Request $r) {
                $d = $r->data();
                Storage::disk('media')->put($d['out_dir'].'/master.m3u8', '#EXTM3U');
                Storage::disk('media')->put($d['out_dir'].'/240p/index.m3u8', '#EXTM3U');
                Storage::disk('media')->put($d['out_dir'].'/240p/seg_000.ts', 'ts');
                $this->renderCalls['assemble'][] = $d;

                return Http::response(['master' => $d['out_dir'].'/master.m3u8', 'mp4' => $d['out_dir'].'/lesson.mp4', 'captions' => $d['out_dir'].'/captions.vtt',
                    'duration' => 42.0, 'bytes' => 5_000_000, 'renditions' => ['240p', '360p', '480p', '720p', 'audio']]);
            },
            "{$base}/v1/papers/extract" => Http::response([
                'questions' => [
                    ['number' => 1, 'stem' => 'A convex lens of focal length 20 cm forms an image; find the object distance.', 'options' => ['30 cm', '10 cm', '40 cm', '15 cm'], 'answer' => '1', 'needs_review' => false, 'review_reason' => null],
                    ['number' => 2, 'stem' => 'See figure', 'options' => [], 'answer' => null, 'needs_review' => true, 'review_reason' => 'Question text too short'],
                ],
                'answers_found' => 1, 'needs_review' => 1,
            ]),
            "{$base}/v1/omr/sheets" => fn () => Http::response('%PDF-1.4 fake sheets', 200, ['Content-Type' => 'application/pdf']),
            "{$base}/v1/omr/read" => fn () => Http::response($this->omrReply ?? ['ok' => false, 'problem' => 'Could not find the four black corner squares.', 'marks' => []]),
            "{$base}/v1/contrib/parse" => fn (Request $r) => Http::response(preg_match('/name="kind".*?\r\n\r\nnotes/s', $r->body())
                ? ['questions' => [], 'traps' => [['trap' => 'Sign of u', 'why_students_fall' => 'Measure from the object', 'how_to_avoid' => 'Measure from the lens']],
                    'flashcards' => [['front' => 'Unit of power?', 'back' => 'Dioptre']], 'notes_markdown' => 'Lens notes from class.', 'source_text_chars' => 40]
                : ['questions' => [
                    ['stem' => 'An object is 30 cm from a convex lens of focal length 10 cm. Where is the image?', 'answer_type' => 'single',
                        'options' => [['label' => 'A', 'text' => '15 cm', 'is_correct' => true], ['label' => 'B', 'text' => '20 cm', 'is_correct' => false],
                            ['label' => 'C', 'text' => '30 cm', 'is_correct' => false], ['label' => 'D', 'text' => '60 cm', 'is_correct' => false]],
                        'numerical_answer' => null, 'tolerance' => null, 'hints' => ['Use the lens formula.'], 'solution_steps' => [], 'has_figure' => false, 'needs_review' => false, 'review_reason' => null],
                    ['stem' => 'A ray passes through the optical centre as shown in the figure. What happens?', 'answer_type' => 'single',
                        'options' => [['label' => 'A', 'text' => 'It bends', 'is_correct' => false], ['label' => 'B', 'text' => 'It goes straight', 'is_correct' => false]],
                        'numerical_answer' => null, 'tolerance' => null, 'hints' => [], 'solution_steps' => [], 'has_figure' => true, 'needs_review' => true, 'review_reason' => 'No answer given'],
                ], 'traps' => [], 'flashcards' => [], 'notes_markdown' => '', 'source_text_chars' => 300]),
            "{$base}/v1/templates/propose" => Http::response([
                'stem' => 'A stone is dropped from a height of {h} m. Taking g = {g} m/s², find its speed just before it hits the ground.',
                'variables' => [['name' => 'h', 'min' => 5, 'max' => 80, 'step' => 5], ['name' => 'g', 'choices' => [9.8, 10]]],
                'constraints' => [],
                'answer' => ['expr' => 'sqrt(2*g*h)', 'decimals' => 1, 'unit' => 'm/s'],
                'distractors' => [
                    ['expr' => '2*g*h', 'why_tempting' => 'Forgot to take the square root of v²'],
                    ['expr' => 'sqrt(g*h)', 'why_tempting' => 'Dropped the 2 in v² = 2gh'],
                    ['expr' => 'g*sqrt(h)', 'why_tempting' => 'Mixed up v = gt with v² = 2gh'],
                ],
                'hints' => ['The stone starts from rest, so u = 0.', 'Use v² = u² + 2gh.'],
                'solution' => ['v² = 2 × {g} × {h} = {=2*g*h:0}', 'v = √{=2*g*h:0} = {=sqrt(2*g*h):1} m/s'],
                'offline' => false,
            ]),
            "{$base}/v1/contrib/assess" => function (Request $r) {
                $q = $r->data()['question'];
                $options = array_map(fn ($o) => $o + ['why_tempting' => ($o['is_correct'] ?? false) ? null : 'Used the mirror formula'], $q['options'] ?? []);

                return Http::response([
                    'completed' => ['pattern_code' => 'contributed', 'level' => 3, 'answer_type' => $q['answer_type'], 'stem' => $q['stem'], 'options' => $options,
                        'numerical_answer' => $q['numerical_answer'] ?? null, 'tolerance' => null, 'hints' => $q['hints'] ?: ['Draw the ray diagram.'],
                        'solution_steps' => $q['solution_steps'] ?: ['1/v = 1/f + 1/u', 'v = 15 cm'], 'concept' => 'Lens formula', 'estimated_seconds' => 80],
                    'added' => ['why each wrong option tempts', 'worked solution'], 'level' => 3,
                    'copy_check' => ['likely_copied' => $this->assessCopied, 'reason' => $this->assessCopied ? 'Mentions “DPP”' : 'No signs of copied material'],
                    'clarity' => [],
                ]);
            },
            "{$base}/v1/papers/tag" => function (Request $request) {
                $candidate = collect($request->data()['candidates'])->first(fn ($c) => str_contains(strtolower($c['topic']), 'lens'))
                    ?? $request->data()['candidates'][0];

                return Http::response(['topic_id' => $candidate['id'], 'pattern_name' => 'Lens formula numericals', 'difficulty' => 3, 'concept' => 'Lens formula']);
            },
        ]);
    }

    protected function sampleTree(): array
    {
        return [
            'style' => 'units', 'title' => 'Syllabus', 'removed_lines' => 12, 'warnings' => [],
            'subjects' => [
                ['name' => 'Physics', 'order' => 1, 'units' => [
                    ['label' => '16', 'title' => 'Optics', 'order' => 1, 'section' => null,
                        'text' => 'Reflection of light, spherical mirrors. Thin lens formula and lens maker formula.',
                        'topics' => [['title' => 'Reflection of light, spherical mirrors, mirror formula', 'order' => 1], ['title' => 'Thin lens formula and lens maker formula', 'order' => 2]]],
                ]],
                ['name' => 'Biology', 'order' => 2, 'units' => [
                    ['label' => '3', 'title' => 'Cell Structure and Function', 'order' => 1, 'section' => null, 'text' => 'Cell theory.',
                        'topics' => [['title' => 'Cell theory and cell as the basic unit of life', 'order' => 1]]],
                ]],
            ],
        ];
    }
}
