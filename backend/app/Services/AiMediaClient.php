<?php

namespace App\Services;

use App\Models\Integration;
use App\Services\Costs\Usage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * HTTP client for the Python AI and media service (services/ai-media).
 * All AI calls go through here so providers, keys and timeouts are managed in one place.
 */
class AiMediaClient
{
    /** Set when the call is made for one student (counts as running cost), else content production. */
    private ?int $studentId = null;

    public function forStudent(int $studentId): static
    {
        $clone = clone $this;
        $clone->studentId = $studentId;

        return $clone;
    }

    private function http(int $timeout = 180): PendingRequest
    {
        $ai = Integration::query()->where('kind', Integration::KIND_AI)->where('is_active', true)->first();
        $headers = $ai ? array_filter(['X-AI-Key' => $ai->credentials['api_key'] ?? null, 'X-AI-Model' => $ai->settings['model'] ?? null]) : [];
        $studentId = $this->studentId;

        return Http::baseUrl(rtrim((string) config('services.ai_media.url'), '/'))
            ->acceptJson()
            ->withHeaders($headers)
            ->timeout($timeout)
            ->withResponseMiddleware(function (ResponseInterface $response) use ($studentId) {
                self::meter($response->getHeaderLine('X-AI-Usage'), $studentId);

                return $response;
            })
            ->retry(2, 500, fn ($e) => ! $e instanceof RequestException || $e->response->serverError(), throw: false);
    }

    /** Records tokens reported by the AI service for one request. */
    private static function meter(string $header, ?int $studentId): void
    {
        if ($header === '') {
            return;
        }
        foreach ((array) json_decode($header, true) as $model => $u) {
            Usage::add('ai', $studentId ? 'student' : 'production', (string) $model, 'tokens_in', (float) ($u['input_tokens'] ?? 0), null, $studentId);
            Usage::add('ai', $studentId ? 'student' : 'production', (string) $model, 'tokens_out', (float) ($u['output_tokens'] ?? 0), null, $studentId);
        }
    }

    /** Checks the HQ AI key with a tiny request. */
    public function testAi(): array
    {
        $response = $this->http(30)->post('/v1/ai/test');

        return $response->successful() ? $response->json() : ['ok' => false, 'message' => self::detail($response)];
    }

    private function post(string $path, array $payload, int $timeout = 180): array
    {
        $response = $this->http($timeout)->post($path, $payload);
        if ($response->failed()) {
            throw new RuntimeException("AI service {$path} failed ({$response->status()}): ".self::detail($response));
        }

        return $response->json();
    }

    /** FastAPI errors carry a string, or a list of field problems for invalid requests. */
    private static function detail(Response $response): string
    {
        $detail = $response->json('detail', $response->body());
        if (is_array($detail)) {
            return collect($detail)->map(fn ($d) => is_array($d) ? implode('.', $d['loc'] ?? []).': '.($d['msg'] ?? '') : (string) $d)->implode('; ');
        }

        return mb_substr((string) $detail, 0, 500);
    }

    public function status(): array
    {
        try {
            $response = $this->http(10)->get('/v1/ai/status');
        } catch (ConnectionException) {
            // The AI service is down or restarting: pages still load and show it as unavailable.
            return ['provider' => 'unavailable', 'offline' => true];
        }

        return $response->successful() ? $response->json() : ['provider' => 'unavailable', 'offline' => true];
    }

    /** Sends a stored PDF (on the local disk) for parsing into a curriculum tree. */
    public function parseSyllabus(string $path): array
    {
        $response = $this->http(120)
            ->attach('file', Storage::disk('local')->get($path), basename($path))
            ->post('/v1/syllabus/parse');
        if ($response->failed()) {
            throw new RuntimeException('Syllabus parsing failed: '.self::detail($response));
        }

        return $response->json();
    }

    public function extractPaper(string $paperPath, ?string $keyPath): array
    {
        $request = $this->http(120)->attach('paper', Storage::disk('local')->get($paperPath), 'paper.pdf');
        if ($keyPath) {
            $request = $request->attach('answer_key', Storage::disk('local')->get($keyPath), 'key.pdf');
        }
        $response = $request->post('/v1/papers/extract');
        if ($response->failed()) {
            throw new RuntimeException('Paper extraction failed: '.self::detail($response));
        }

        return $response->json();
    }

    public function tag(string $examName, string $question, array $candidates): array
    {
        return $this->post('/v1/papers/tag', compact('candidates') + ['exam_name' => $examName, 'question' => $question], 60);
    }

    public function patterns(array $context, array $pastQuestions): array
    {
        return $this->post('/v1/generate/patterns', ['context' => $context, 'past_questions' => $pastQuestions]);
    }

    public function topicPack(array $context, array $patternNames): array
    {
        return $this->post('/v1/generate/topic-pack', ['context' => $context, 'pattern_names' => $patternNames], 300);
    }

    /** Sprint 18B: one chunk of a topic's video set. */
    public function lessonChunk(array $context, string $kind, array $extra = []): array
    {
        return $this->post('/v1/lessons/chunk', ['context' => $context, 'kind' => $kind] + $extra, 300);
    }

    /** Sprint 19D: English–Kannada science words for a chapter. */
    public function glossary(array $payload): array
    {
        return $this->post('/v1/glossary/draft', $payload, 120);
    }

    /** Sprint 24D: a batch of texts (keyed) into another language; lines that lose a number or formula come back missing. */
    public function translate(string $language, string $kind, array $texts): array
    {
        return $this->post('/v1/translate', ['language' => $language, 'kind' => $kind, 'texts' => $texts], 180);
    }

    /** Sprint 19B: links between a chapter's topics. */
    public function conceptMap(array $payload): array
    {
        return $this->post('/v1/chapters/concept-map', $payload, 60);
    }

    /** Sprint 20C: MVA's own worked solution for a past-paper question, checked against NTA's key. */
    public function pastSolve(array $payload): array
    {
        return $this->post('/v1/past/solve', $payload, 60);
    }

    /** Sprint 18C: kind check of a student's own explanation (got_it / almost / not_yet). */
    public function explainBack(array $payload): array
    {
        return $this->post('/v1/check/explain', $payload, 30);
    }

    public function questions(array $context, array $pattern, int $level, int $count, array $avoidStems): array
    {
        return $this->post('/v1/generate/questions', [
            'context' => $context, 'pattern' => $pattern, 'level' => $level, 'count' => $count, 'avoid_stems' => $avoidStems,
        ], 300);
    }

    /** A student's doubt to the subject's AI teacher (Sprint 4C). Use forStudent() so the tokens count for that student. */
    public function ask(array $payload): array
    {
        return $this->post('/v1/ai/ask', $payload, 60);
    }

    /** Page builder drafts (Sprint 8B): block text, a theme or an illustration from an idea. */
    public function siteDraft(array $payload): array
    {
        return $this->post('/v1/ai/site-draft', $payload, 120);
    }

    /** Saathi (Sprint 12B): an AI companion for feelings. */
    public function saathi(array $payload): array
    {
        return $this->post('/v1/ai/saathi', $payload, 60);
    }

    /** Ask Mayura (Sprint 7B): a doubt from anywhere, with an optional photo of the question. */
    public function mayura(array $payload): array
    {
        return $this->post('/v1/ai/mayura', $payload, 90);
    }

    public function solve(array $context, array $question): array
    {
        return $this->post('/v1/check/solve', ['context' => $context, 'question' => $question]);
    }

    public function syllabusCheck(array $context, string $text): array
    {
        return $this->post('/v1/check/syllabus', ['context' => $context, 'text' => $text], 60);
    }

    public function readability(string $text): array
    {
        return $this->post('/v1/check/readability', ['text' => $text], 30);
    }

    public function modelPrompts(array $models): array
    {
        return $this->post('/v1/generate/model-prompts', ['models' => $models], 300);
    }

    /** Sends a stored GLB for inspection (size, triangles, textures, named parts, budget). */
    public function inspectModel(string $path): array
    {
        return $this->upload('/v1/models/inspect', $path, 120);
    }

    /** Returns ['inspection' => [...], 'glb_base64' => '...'], or null when the optimiser is not installed. */
    public function optimiseModel(string $path): ?array
    {
        $response = $this->http(400)->attach('file', Storage::disk('local')->get($path), 'model.glb')->post('/v1/models/optimise');
        if ($response->status() === 503) {
            return null;
        }
        if ($response->failed()) {
            throw new RuntimeException('Model optimisation failed: '.self::detail($response));
        }

        return $response->json();
    }

    public function voices(): array
    {
        try {
            $response = $this->http(10)->get('/v1/voice/voices');
        } catch (ConnectionException) {
            return [];
        }

        return $response->successful() ? $response->json() : [];
    }

    public function testVoice(array $payload): array
    {
        return $this->post('/v1/voice/test', $payload, 60);
    }

    public function testAvatar(array $payload): array
    {
        return $this->post('/v1/avatar/test', $payload, 60);
    }

    private function upload(string $endpoint, string $path, int $timeout): array
    {
        $response = $this->http($timeout)->attach('file', Storage::disk('local')->get($path), basename($path))->post($endpoint);
        if ($response->failed()) {
            throw new RuntimeException(self::detail($response));
        }

        return $response->json();
    }

    /** Four PNG views (base64) of a stored model, or null when the renderer is not installed. */
    public function turntable(string $path): ?array
    {
        $response = $this->http(180)->attach('file', Storage::disk('local')->get($path), 'model.glb')->post('/v1/models/turntable');
        if ($response->status() === 503) {
            return null;
        }
        if ($response->failed()) {
            throw new RuntimeException('Model preview failed: '.self::detail($response));
        }

        return $response->json();
    }

    public function lookCheck(array $payload): array
    {
        return $this->post('/v1/models/look-check', $payload, 120);
    }

    public function sceneDraft(array $payload): array
    {
        return $this->post('/v1/generate/scene-draft', $payload, 180);
    }

    public function mediaStatus(): array
    {
        $response = $this->http(10)->get('/v1/media/status');

        return $response->successful() ? $response->json() : ['ffmpeg' => false, 'renderer' => false];
    }

    public function narrate(array $voice, array $lines, string $outDir): array
    {
        return $this->post('/v1/media/narrate', ['voice' => $voice, 'lines' => $lines, 'out_dir' => $outDir], 600);
    }

    public function renderScene(array $payload): array
    {
        return $this->post('/v1/media/render-scene', $payload, 3600);
    }

    public function avatarStart(array $payload): array
    {
        return $this->post('/v1/media/avatar/start', $payload, 60);
    }

    public function avatarStatus(array $payload): array
    {
        return $this->post('/v1/media/avatar/status', $payload, 60);
    }

    public function fetchClip(array $payload): array
    {
        return $this->post('/v1/media/fetch-clip', $payload, 900);
    }

    public function assemble(array $payload): array
    {
        return $this->post('/v1/media/assemble', $payload, 3600);
    }

    /**
     * Sprint 13: splits a contributor's sheet (typed text or a stored PDF, Word file or photo)
     * into draft questions, or notes into traps and flashcards. Never invents an answer.
     */
    public function contribParse(string $kind, string $text = '', ?string $path = null): array
    {
        $request = $this->http(300)->asMultipart(); // FastAPI reads form fields here, not JSON
        if ($path) {
            $request = $request->attach('file', Storage::disk('local')->get($path), basename($path));
        }
        $response = $request->post('/v1/contrib/parse', ['kind' => $kind, 'text' => $text]);
        if ($response->failed()) {
            throw new RuntimeException(self::detail($response));
        }

        return $response->json();
    }

    /** Sprint 13: quality report for one contributed question (fills what is missing, level, signs of copying). */
    /** Sprint 16A: proposes a parametric template (variables, formulas, wrong-option formulas) for a question. */
    public function templatise(array $context, array $question): array
    {
        return $this->post('/v1/templates/propose', ['context' => $context, 'question' => $question], 120);
    }

    public function contribAssess(array $context, array $question): array
    {
        return $this->post('/v1/contrib/assess', ['context' => $context, 'question' => $question], 120);
    }

    /** Sprint 14B: printable answer sheets as one PDF. @param list<array{code:int, title:string, name:string, questions:int}> $sheets */
    public function omrSheets(array $sheets): string
    {
        $response = $this->http(120)->post('/v1/omr/sheets', ['sheets' => $sheets]);
        if ($response->failed()) {
            throw new RuntimeException(self::detail($response));
        }

        return $response->body();
    }

    /** Sprint 14B: reads a photo of a filled answer sheet (its code and every bubble). */
    public function omrRead(string $path, int $questions, bool $multiple = false): array
    {
        $response = $this->http(120)->asMultipart()
            ->attach('file', Storage::disk('local')->get($path), basename($path))
            ->post('/v1/omr/read', ['questions' => (string) $questions, 'multiple' => $multiple ? 'true' : 'false']);
        if ($response->failed()) {
            throw new RuntimeException(self::detail($response));
        }

        return $response->json();
    }
}
