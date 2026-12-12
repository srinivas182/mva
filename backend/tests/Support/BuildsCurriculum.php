<?php

namespace Tests\Support;

use App\Models\Exam;
use App\Models\SyllabusImport;
use App\Models\Topic;
use App\Models\User;
use App\Services\Content\SyllabusImporter;

trait BuildsCurriculum
{
    protected function examWithCurriculum(string $code = 'neet-ug', string $name = 'NEET UG', ?array $tree = null): Exam
    {
        $exam = Exam::create(['code' => $code, 'name' => $name, 'settings' => ['answer_types' => ['single']]]);
        $import = $exam->syllabusImports()->create([
            'original_name' => 's.pdf', 'file_path' => 's.pdf', 'status' => SyllabusImport::STATUS_PARSED,
            'tree' => $tree ?? ['subjects' => $this->sampleTree()['subjects']],
        ]);
        app(SyllabusImporter::class)->confirm($import, User::factory()->hqAdmin()->create());

        return $exam->fresh();
    }

    protected function topicTitled(Exam $exam, string $needle): Topic
    {
        return Topic::query()->whereHas('unit.subject', fn ($q) => $q->where('exam_id', $exam->id))
            ->where('title', 'like', "%{$needle}%")->firstOrFail();
    }
}
