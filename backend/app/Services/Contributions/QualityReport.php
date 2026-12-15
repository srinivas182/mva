<?php

namespace App\Services\Contributions;

use App\Enums\ReviewStatus;
use App\Models\ContributionItem;
use App\Models\Question;
use App\Services\AiMediaClient;
use App\Services\Content\Publishing;
use App\Services\Content\QuestionChecker;
use Illuminate\Support\Str;
use Throwable;

/**
 * The AI quality report for one contributed item (Sprint 13B).
 *
 * Questions: the AI fills what the contributor left out (hints, worked solution, why each
 * wrong option tempts) without changing their stem, options or answer, estimates the level
 * and looks for signs of copying. Then the same automatic checks as generated content run:
 * an independent solve must agree with the contributor's answer, no near-duplicate of our bank
 * or past papers, inside the syllabus; reading level is advice only.
 *
 * Results:
 * - looks copied → back to the contributor, who confirms it is their own (then HQ decides);
 * - passed every check, contributor trusted, publishing open → live at once, HQ still approves;
 * - otherwise → waits for HQ with the report.
 */
class QualityReport
{
    /** Words that suggest a coaching institute's printed material (same list as the AI service). */
    public const COPY_MARKS = '/(©|\(c\)\s*\d{4}|all rights reserved|\ballen\b|\baakash\b|\bresonance\b|\bfiitjee\b|\bphysics\s*wallah\b|\bdpp\b|\bmodule\b|\bsheet\s*(?:no|#)|\bvidyamandir\b|\bnarayana\b|\bsri\s*chaitanya\b)/i';

    public function __construct(
        private readonly AiMediaClient $ai,
        private readonly QuestionChecker $checker,
        private readonly Production $production,
    ) {}

    public function run(ContributionItem $item): void
    {
        $item->loadMissing(['contribution', 'user', 'question']);
        try {
            match ($item->kind) {
                'question' => $this->question($item),
                'note' => $this->note($item),
                default => $this->file($item),
            };
        } catch (Throwable $e) {
            $item->update([
                'status' => 'in_review', 'quality_passed' => false,
                'quality' => ['error' => 'The automatic check could not run: '.Str::limit($e->getMessage(), 300).' HQ will look at it.'],
            ]);
        }
    }

    private function question(ContributionItem $item): void
    {
        $topic = $item->topic()->with('unit.subject.exam')->firstOrFail();
        $draft = $item->payload;
        $r = $this->ai->contribAssess($topic->aiContext(), array_intersect_key($draft, array_flip(
            ['stem', 'answer_type', 'options', 'numerical_answer', 'tolerance', 'hints', 'solution_steps', 'has_figure'],
        )));
        $done = $r['completed'];

        $question = $item->question ?? new Question;
        $question->fill([
            'topic_id' => $topic->id, 'pattern_id' => $item->pattern_id, 'level' => $item->level ?: (int) $r['level'],
            'answer_type' => $done['answer_type'], 'stem' => $done['stem'], 'options' => $done['options'] ?? [],
            'numerical_answer' => $done['numerical_answer'] ?? null, 'tolerance' => $done['tolerance'] ?? null,
            'hints' => $done['hints'], 'solution_steps' => $done['solution_steps'], 'concept' => Str::limit((string) ($done['concept'] ?? ''), 250, ''),
            'estimated_seconds' => (int) ($done['estimated_seconds'] ?? 90), 'status' => ReviewStatus::Contributed, 'source' => 'contributor',
            'contributor_id' => $item->user_id, 'figure_path' => $item->figure_path,
        ]);
        $isNew = ! $question->exists;
        if (! $isNew) {
            $question->version = $question->version + 1; // sent again after HQ's note
        }
        $question->save();
        $question->recordVersion($item->user, $isNew ? 'Sent by a contributor' : 'Changed by the contributor and sent again');
        $this->checker->run($question);
        $question->refresh();

        $copied = (bool) ($r['copy_check']['likely_copied'] ?? false);
        $ownConfirmed = (bool) ($draft['own_confirmed'] ?? false);
        $needsFigure = (bool) ($draft['has_figure'] ?? false) && ! $item->figure_path;
        $passed = ! $question->flagged && ! $copied && ! $needsFigure;
        $quality = [
            'checks' => $question->checks, 'added' => $r['added'] ?? [], 'level_estimate' => (int) $r['level'],
            'copy' => $r['copy_check'] + ['confirmed_own' => $ownConfirmed], 'clarity' => $r['clarity'] ?? [],
            'figure' => ['needed' => (bool) ($draft['has_figure'] ?? false), 'attached' => (bool) $item->figure_path],
            'checked_at' => now()->toIso8601String(),
        ];
        $item->setRelation('question', $question);
        $item->fill([
            'question_id' => $question->id, 'quality' => $quality, 'quality_passed' => $passed,
            'fills_gap' => Wanted::isGap($item->pattern_id, $question->level),
        ]);

        if ($copied && ! $ownConfirmed) {
            $item->fill(['status' => 'changes_requested', 'hq_note' => 'This looks copied ('.($r['copy_check']['reason'] ?? 'printed material').'). If it is your own work, tick "This is my own question" and send it again; HQ will then decide.'])->save();

            return;
        }
        $item->fill(['status' => 'in_review'])->save();
        if ($passed && Contributing::trusted($item->user) && ! Publishing::expertApproval()) {
            $this->production->goLive($item);
        }
    }

    private function note(ContributionItem $item): void
    {
        $p = $item->payload;
        $text = trim(($p['notes_markdown'] ?? '').' '.collect($p['traps'] ?? [])->pluck('trap')->implode(' '));
        $copied = (bool) preg_match(self::COPY_MARKS, $text, $m);
        $reading = null;
        try {
            $r = $this->ai->readability(Str::limit($text, 8000, ''));
            $reading = ['advisory' => true, 'tips' => $r['issues'] ?? [], 'reading_ease' => $r['flesch_reading_ease'] ?? null];
        } catch (Throwable) {
            // advice only
        }
        $item->update([
            'status' => 'in_review', 'quality_passed' => ! $copied,
            'quality' => [
                'copy' => ['likely_copied' => $copied, 'reason' => $copied ? 'Mentions “'.$m[0].'”' : 'No signs of copied material'],
                'readability' => $reading, 'traps' => count($p['traps'] ?? []), 'flashcards' => count($p['flashcards'] ?? []),
                'checked_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /** Past papers and 3D models are checked when HQ approves them (paper reading; the model library's own checks). */
    private function file(ContributionItem $item): void
    {
        $item->update([
            'status' => 'in_review', 'quality_passed' => true,
            'quality' => ['note' => $item->kind === 'model'
                ? 'After approval the model goes through the 3D library checks (size, triangles, textures, look-check) like any other model.'
                : 'After approval the paper is read into questions and tagged, like a paper uploaded by HQ.',
                'checked_at' => now()->toIso8601String()],
        ]);
    }
}
