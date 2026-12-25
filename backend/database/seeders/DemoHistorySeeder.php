<?php

namespace Database\Seeders;

use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use Illuminate\Database\Seeder;

/**
 * Sprint 20E: some practice history for a demo student, so walkthroughs and expert reviews see real
 * scores, ladders and readiness instead of zeros. Uses only demo questions, spread over the last ten
 * days. Run with DEMO_STUDENT_PHONE set to the student's number (default: the first student).
 */
class DemoHistorySeeder extends Seeder
{
    /** Right and total answers per level, for each demo topic's questions. */
    private const PLAN = [1 => [4, 4], 2 => [5, 6], 3 => [4, 5], 4 => [2, 4], 5 => [1, 2]];

    public function run(): void
    {
        $phone = env('DEMO_STUDENT_PHONE');
        $student = $phone ? Student::query()->where('phone', $phone)->first() : Student::query()->orderBy('id')->first();
        if (! $student) {
            $this->command?->warn('No student to give history to.');

            return;
        }
        $byTopic = Question::query()->with('topic:id,unit_id')->where('source', 'demo')->whereNotNull('topic_id')->get()->groupBy('topic_id');
        $made = 0;
        foreach ($byTopic as $questions) {
            $unitId = $questions->first()->topic?->unit_id;
            $session = PracticeSession::query()->create(['student_id' => $student->id, 'unit_id' => $unitId, 'kind' => 'practice', 'level_start' => 1, 'level' => 3,
                'level_best' => 4, 'size' => 21, 'status' => 'completed', 'completed_at' => now()->subDay()]);
            foreach (self::PLAN as $level => [$right, $total]) {
                $pool = $questions->where('level', $level)->values();
                for ($i = 0; $i < $total && $pool->isNotEmpty(); $i++) {
                    $q = $pool[$i % $pool->count()];
                    $at = now()->subDays(10 - $level - ($i % 3))->setTime(18, 10 + $i);
                    $a = new PracticeAttempt(['practice_session_id' => $session->id, 'student_id' => $student->id, 'question_id' => $q->id, 'unit_id' => $unitId,
                        'level' => $level, 'answer' => ['value' => 'demo'], 'correct' => $i < $right, 'seconds' => 40 + 15 * $level]);
                    $a->created_at = $at;
                    $a->updated_at = $at;
                    $a->save();
                    $made++;
                }
            }
        }
        $this->command?->info("Demo history: {$made} answers for {$student->name}.");
    }
}
