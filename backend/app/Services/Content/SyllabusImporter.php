<?php

namespace App\Services\Content;

use App\Models\Exam;
use App\Models\Subject;
use App\Models\SyllabusImport;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a confirmed syllabus tree into subjects, units and topics.
 *
 * Re-importing (e.g. next year's syllabus) merges by name: new subjects, units and topics are
 * added, changed unit text is updated, and nothing with existing content is deleted. The
 * result lists the units that changed so HQ regenerates only those.
 */
class SyllabusImporter
{
    public function __construct(private readonly TopicLinker $linker) {}

    /** Validates and normalises a tree edited by HQ. */
    public function normaliseTree(array $tree): array
    {
        $subjects = [];
        foreach ($tree['subjects'] ?? [] as $s) {
            $name = trim((string) ($s['name'] ?? ''));
            $units = [];
            foreach ($s['units'] ?? [] as $u) {
                $title = trim((string) ($u['title'] ?? ''));
                if ($title === '') {
                    continue;
                }
                $topics = collect($u['topics'] ?? [])
                    ->map(fn ($t) => trim((string) (is_array($t) ? ($t['title'] ?? '') : $t)))
                    ->filter()->unique()->values()
                    ->map(fn ($t, $i) => ['title' => mb_substr($t, 0, 400), 'order' => $i + 1])->all();
                $units[] = [
                    'label' => trim((string) ($u['label'] ?? count($units) + 1)),
                    'title' => mb_substr($title, 0, 255),
                    'section' => ($u['section'] ?? null) ?: null,
                    'text' => (string) ($u['text'] ?? ''),
                    'topics' => $topics,
                ];
            }
            if ($name !== '' && $units !== []) {
                $subjects[] = ['name' => $name, 'units' => $units];
            }
        }
        if ($subjects === []) {
            throw ValidationException::withMessages(['tree' => 'The syllabus has no subjects with units.']);
        }
        foreach ($subjects as $s) {
            foreach ($s['units'] as $u) {
                if ($u['topics'] === []) {
                    throw ValidationException::withMessages(['tree' => "{$s['name']} › {$u['title']} has no topics."]);
                }
            }
        }

        return ['subjects' => $subjects];
    }

    /**
     * @return array{subjects_added:int, units_added:int, units_changed:list<int>, topics_added:int, topics_linked:int}
     */
    public function confirm(SyllabusImport $import, User $user): array
    {
        if (! $import->isEditable()) {
            throw ValidationException::withMessages(['import' => 'Only a parsed syllabus can be confirmed.']);
        }
        $tree = $this->normaliseTree($import->tree ?? []);

        $result = DB::transaction(function () use ($import, $tree, $user) {
            $stats = ['subjects_added' => 0, 'units_added' => 0, 'units_changed' => [], 'topics_added' => 0];
            $exam = $import->exam;
            foreach ($tree['subjects'] as $si => $s) {
                $subject = $this->findOrCreateSubject($exam, $s['name'], $si + 1, $stats);
                foreach ($s['units'] as $ui => $u) {
                    $unit = $subject->units()->get()->first(fn (Unit $x) => mb_strtolower($x->title) === mb_strtolower($u['title']));
                    if (! $unit) {
                        $unit = $subject->units()->create([
                            'label' => $u['label'], 'title' => $u['title'], 'section' => $u['section'],
                            'syllabus_text' => $u['text'], 'position' => $ui + 1,
                        ]);
                        $stats['units_added']++;
                    } else {
                        if (trim((string) $unit->syllabus_text) !== trim($u['text'])) {
                            $stats['units_changed'][] = $unit->id;
                        }
                        $unit->update(['label' => $u['label'], 'section' => $u['section'], 'syllabus_text' => $u['text'], 'position' => $ui + 1]);
                    }
                    $existing = $unit->topics()->pluck('title')->map(fn ($t) => mb_strtolower($t))->all();
                    $position = $unit->topics()->max('position') ?? 0;
                    foreach ($u['topics'] as $t) {
                        if (! in_array(mb_strtolower($t['title']), $existing, true)) {
                            $unit->topics()->create(['title' => $t['title'], 'position' => ++$position]);
                            $stats['topics_added']++;
                            if (! in_array($unit->id, $stats['units_changed'], true) && $unit->wasRecentlyCreated === false) {
                                $stats['units_changed'][] = $unit->id;
                            }
                        }
                    }
                }
            }
            $import->update([
                'status' => SyllabusImport::STATUS_CONFIRMED, 'confirmed_by' => $user->id, 'confirmed_at' => now(),
                'tree' => $tree,
            ]);

            return $stats;
        });

        $result['topics_linked'] = $this->linker->linkExam($import->exam);

        return $result;
    }

    private function findOrCreateSubject(Exam $exam, string $name, int $position, array &$stats): Subject
    {
        $subject = $exam->subjects()->get()->first(fn (Subject $s) => mb_strtolower($s->name) === mb_strtolower($name));
        if ($subject) {
            return $subject;
        }
        $stats['subjects_added']++;

        return $exam->subjects()->create(['name' => $name, 'position' => $position]);
    }

    /** Topics in an exam, for counts on screens. */
    public static function topicCount(Exam $exam): int
    {
        return Topic::query()->whereHas('unit.subject', fn ($q) => $q->where('exam_id', $exam->id))->count();
    }
}
