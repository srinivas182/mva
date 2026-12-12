<?php

namespace App\Services\Content;

use App\Models\Exam;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Support\TextFingerprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Links topics that teach the same thing in different exams (e.g. NEET Optics and JEE Main
 * Optics) into one topic group, so lessons are made once. HQ can link or unlink by hand.
 */
class TopicLinker
{
    public const AUTO_LINK_SCORE = 0.6;

    /** Puts every unlinked topic of the exam into a group; returns how many joined another exam's group. */
    public function linkExam(Exam $exam): int
    {
        $topics = Topic::query()->with('unit.subject')
            ->whereHas('unit.subject', fn ($q) => $q->where('exam_id', $exam->id))
            ->whereNull('topic_group_id')->get();
        $linked = 0;

        foreach ($topics->groupBy(fn (Topic $t) => mb_strtolower($t->unit->subject->name)) as $subject => $subjectTopics) {
            $others = $this->otherExamTopics($exam, $subject);
            foreach ($subjectTopics as $topic) {
                [$match, $score] = $this->bestMatch($topic, $others);
                DB::transaction(function () use ($topic, $match, $score, &$linked) {
                    if ($match && $score >= self::AUTO_LINK_SCORE) {
                        $topic->update(['topic_group_id' => $match->topic_group_id]);
                        $linked++;
                    } else {
                        $group = TopicGroup::create(['subject' => $topic->unit->subject->name, 'title' => $topic->title]);
                        $topic->update(['topic_group_id' => $group->id]);
                    }
                });
            }
        }

        return $linked;
    }

    /** Moves a topic into another topic's group (manual link). */
    public function link(Topic $topic, Topic $target): void
    {
        if ($target->topic_group_id === null) {
            $target->update(['topic_group_id' => TopicGroup::create([
                'subject' => $target->unit->subject->name, 'title' => $target->title,
            ])->id]);
        }
        $topic->update(['topic_group_id' => $target->topic_group_id]);
    }

    /** Gives a topic its own group again (manual unlink). Content stays with the old group. */
    public function unlink(Topic $topic): void
    {
        $group = TopicGroup::create(['subject' => $topic->unit->subject->name, 'title' => $topic->title]);
        $topic->update(['topic_group_id' => $group->id]);
    }

    /** @return Collection<int, Topic> */
    private function otherExamTopics(Exam $exam, string $subject): Collection
    {
        return Topic::query()->with('unit.subject')
            ->whereNotNull('topic_group_id')
            ->whereHas('unit.subject', fn ($q) => $q->where('exam_id', '!=', $exam->id)->whereRaw('lower(name) = ?', [$subject]))
            ->get();
    }

    /** @return array{0: ?Topic, 1: float} */
    public function bestMatch(Topic $topic, Collection $candidates): array
    {
        $best = null;
        $bestScore = 0.0;
        foreach ($candidates as $candidate) {
            $score = 0.7 * $this->wordSimilarity($topic->title, $candidate->title)
                + 0.3 * $this->wordSimilarity($topic->unit->title, $candidate->unit->title);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$candidate, $score];
            }
        }

        return [$best, round($bestScore, 3)];
    }

    private function wordSimilarity(string $a, string $b): float
    {
        $wa = TextFingerprint::shingles($a, 1);
        $wb = TextFingerprint::shingles($b, 1);
        if ($wa === [] || $wb === []) {
            return 0.0;
        }
        $i = count(array_intersect_key($wa, $wb));

        return $i / (count($wa) + count($wb) - $i);
    }
}
