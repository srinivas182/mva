<?php

namespace App\Jobs;

use App\Models\SyllabusImport;
use App\Services\AiMediaClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ParseSyllabus implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public SyllabusImport $import) {}

    public function handle(AiMediaClient $ai): void
    {
        $tree = $ai->parseSyllabus($this->import->file_path);
        $this->import->update([
            'status' => SyllabusImport::STATUS_PARSED,
            'style' => $tree['style'] ?? null,
            'title' => $tree['title'] ?? null,
            'tree' => ['subjects' => $tree['subjects'] ?? []],
            'warnings' => $tree['warnings'] ?? [],
            'removed_lines' => $tree['removed_lines'] ?? 0,
            'error' => null,
        ]);
    }

    public function failed(Throwable $e): void
    {
        $this->import->update(['status' => SyllabusImport::STATUS_FAILED, 'error' => mb_substr($e->getMessage(), 0, 1000)]);
    }
}
