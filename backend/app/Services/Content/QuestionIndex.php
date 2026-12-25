<?php

namespace App\Services\Content;

use App\Models\PastQuestion;
use App\Models\Question;
use App\Support\TextFingerprint;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 16B: keeps every question and past question findable by MinHash bucket, so the duplicate
 * check looks across all topics and exams but compares only the few texts that could be close.
 */
class QuestionIndex
{
    /**
     * One template, or one skeleton, is one family. Very short stems (under six words) get no skeleton
     * family: "Find x" and "Find y" are not the same question.
     */
    public static function familyOf(Question $q): ?string
    {
        if ($q->template_id) {
            return 't:'.$q->template_id;
        }
        $words = count(array_filter(explode(' ', TextFingerprint::normalise((string) $q->stem))));

        return $words >= 6 ? 's:'.substr((string) $q->skeleton, 0, 40) : null;
    }

    public static function pastText(PastQuestion $p): string
    {
        return trim($p->stem.' '.implode(' ', $p->options ?? []));
    }

    public function index(string $owner, int $id, string $text): void
    {
        DB::table('question_bands')->where('owner', $owner)->where('owner_id', $id)->delete();
        $rows = [];
        foreach (TextFingerprint::bands($text) as $band => $bucket) {
            $rows[] = ['owner' => $owner, 'owner_id' => $id, 'band' => $band, 'bucket' => $bucket];
        }
        if ($rows) {
            DB::table('question_bands')->insert($rows);
        }
    }

    public function forget(string $owner, int $id): void
    {
        DB::table('question_bands')->where('owner', $owner)->where('owner_id', $id)->delete();
    }

    /**
     * Ids that share at least one bucket with the text.
     *
     * @return array{q: list<int>, p: list<int>}
     */
    public function candidates(string $text, int $limit = 200): array
    {
        $bands = TextFingerprint::bands($text);
        if ($bands === []) {
            return ['q' => [], 'p' => []];
        }
        $rows = DB::table('question_bands')->where(function ($w) use ($bands) {
            foreach ($bands as $band => $bucket) {
                $w->orWhere(fn ($x) => $x->where('band', $band)->where('bucket', $bucket));
            }
        })->selectRaw('owner, owner_id, count(*) as hits')->groupBy('owner', 'owner_id')->orderByDesc('hits')->limit($limit)->get();

        return [
            'q' => $rows->where('owner', 'q')->pluck('owner_id')->map(fn ($v) => (int) $v)->values()->all(),
            'p' => $rows->where('owner', 'p')->pluck('owner_id')->map(fn ($v) => (int) $v)->values()->all(),
        ];
    }

    /** Builds skeletons, families and buckets for everything (safe to run again). */
    public function rebuild(): array
    {
        $done = ['questions' => 0, 'past' => 0];
        Question::query()->orderBy('id')->chunkById(500, function ($chunk) use (&$done) {
            foreach ($chunk as $q) {
                $q->skeleton = TextFingerprint::skeleton($q->stem);
                $q->family_key = self::familyOf($q);
                $q->saveQuietly();
                $this->index('q', $q->id, $q->comparableText());
                $done['questions']++;
            }
        });
        PastQuestion::query()->orderBy('id')->chunkById(500, function ($chunk) use (&$done) {
            foreach ($chunk as $p) {
                $p->skeleton = TextFingerprint::skeleton((string) $p->stem);
                $p->saveQuietly();
                $this->index('p', $p->id, self::pastText($p));
                $done['past']++;
            }
        });

        return $done;
    }
}
