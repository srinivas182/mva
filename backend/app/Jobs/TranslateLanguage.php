<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Services\Languages\Translator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Sprint 24D: HQ's "Draft what is missing" for one language and one part (app words, questions or lessons). */
class TranslateLanguage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public string $language, public string $part, public int $by) {}

    public function handle(Translator $translator): void
    {
        $key = "translate:{$this->language}:{$this->part}";
        Cache::put($key, ['state' => 'running', 'at' => now()->toIso8601String()], 7200);
        try {
            $n = match ($this->part) {
                'ui' => $translator->fillUi($this->language),
                'questions' => $translator->fillQuestions($this->language),
                'lessons' => $translator->fillLessons($this->language),
            };
            Cache::put($key, ['state' => 'done', 'saved' => $n, 'at' => now()->toIso8601String()], 86400);
            AuditLog::record('language.translated', null, ['code' => $this->language, 'part' => $this->part, 'saved' => $n], 'user', $this->by);
        } catch (\Throwable $e) {
            Cache::put($key, ['state' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300), 'at' => now()->toIso8601String()], 86400);
        }
    }
}
