<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * HTTP client for the Python AI and media service (services/ai-media).
 * All AI calls go through here so providers, keys and timeouts are managed in one place.
 */
class AiMediaClient
{
    private function http(int $timeout = 180): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.ai_media.url'), '/'))
            ->acceptJson()
            ->timeout($timeout)
            ->retry(2, 500, fn ($e) => ! $e instanceof RequestException || $e->response->serverError(), throw: false);
    }

    private function post(string $path, array $payload, int $timeout = 180): array
    {
        $response = $this->http($timeout)->post($path, $payload);
        if ($response->failed()) {
            throw new RuntimeException("AI service {$path} failed ({$response->status()}): ".$response->json('detail', $response->body()));
        }

        return $response->json();
    }

    public function status(): array
    {
        $response = $this->http(10)->get('/v1/ai/status');

        return $response->successful() ? $response->json() : ['provider' => 'unavailable', 'offline' => true];
    }

    /** Sends a stored PDF (on the local disk) for parsing into a curriculum tree. */
    public function parseSyllabus(string $path): array
    {
        $response = $this->http(120)
            ->attach('file', Storage::disk('local')->get($path), basename($path))
            ->post('/v1/syllabus/parse');
        if ($response->failed()) {
            throw new RuntimeException('Syllabus parsing failed: '.$response->json('detail', $response->body()));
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
            throw new RuntimeException('Paper extraction failed: '.$response->json('detail', $response->body()));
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

    public function questions(array $context, array $pattern, int $level, int $count, array $avoidStems): array
    {
        return $this->post('/v1/generate/questions', [
            'context' => $context, 'pattern' => $pattern, 'level' => $level, 'count' => $count, 'avoid_stems' => $avoidStems,
        ], 300);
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
            throw new RuntimeException('Model optimisation failed: '.$response->json('detail', $response->body()));
        }

        return $response->json();
    }

    public function voices(): array
    {
        $response = $this->http(10)->get('/v1/voice/voices');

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
            throw new RuntimeException($response->json('detail', $response->body()));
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
            throw new RuntimeException('Model preview failed: '.$response->json('detail', $response->body()));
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
}
