<?php

namespace App\Services\College;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\BatchStudent;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\GroupBlock;
use App\Models\GroupChallenge;
use App\Models\GroupChallengeAnswer;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\GroupReport;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Learning\DiagnosticEngine;
use App\Services\Learning\Practice;
use App\Support\Levels;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 10D: study groups. College groups (one per batch), open groups run by MVA (nicknames,
 * joined from a list) and friends groups (invite code). Inside: a shared weekly goal, a weekly
 * 10-question challenge shown only as the group's result, cheers, "studying now", shared
 * questions and flashcards, and preset messages. No free-text chat (friends chat: Sprint 10F,
 * off by default). Report and block everywhere; repeated reports hide a member until HQ looks.
 */
class Groups
{
    public const PRESETS = [
        'starting' => 'Starting a study session now',
        'stuck' => 'Stuck on this one',
        'done' => 'Done for today!',
        'one_more' => 'One more chapter today',
        'helped' => 'That helped, thanks!',
        'test_soon' => 'Test coming up. Wish me luck!',
    ];

    public const CHEERS = ['clap' => '👏', 'fire' => '🔥', 'strong' => '💪', 'star' => '⭐'];

    public const REPORT_REASONS = ['unkind' => 'Unkind or hurtful', 'spam' => 'Spam or off-topic', 'personal' => 'Shares personal details', 'other' => 'Something else'];

    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function setting(string $key): mixed
    {
        $defaults = ['open_max' => 50, 'friends_max' => 10, 'open_on' => true, 'report_threshold' => 3, 'chat_on' => false];

        return AppSetting::get("groups.{$key}", $defaults[$key]);
    }

    public static function week(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Kolkata')->startOfWeek();
    }

    /** Keeps college groups in step with batches: a student active in a batch is in its group unless they left it. */
    public function syncCollege(Student $student): void
    {
        $batches = BatchStudent::query()->with('batch.partner')->where('student_id', $student->id)->where('status', 'active')->get()->pluck('batch')->filter(fn ($b) => $b?->active);
        foreach ($batches as $b) {
            $g = StudyGroup::query()->firstOrCreate(['batch_id' => $b->id], ['kind' => 'college', 'name' => $b->name.' · '.$b->partner->name,
                'exam_choice' => $b->exam_choice, 'exam_year' => $b->exam_year, 'goal_kind' => 'questions']);
            // Classmates who joined the batch are in the group too (unless they chose to leave it).
            $have = GroupMember::query()->where('study_group_id', $g->id)->pluck('student_id')->all();
            foreach (array_diff($b->activeStudentIds(), $have) as $sid) {
                GroupMember::query()->create(['study_group_id' => $g->id, 'student_id' => $sid]);
            }
        }
        // Students who left the batch leave its group too.
        GroupMember::query()->where('student_id', $student->id)->whereNull('left_at')
            ->whereIn('study_group_id', StudyGroup::query()->where('kind', 'college')->whereNotIn('batch_id', $batches->pluck('id'))->pluck('id'))
            ->update(['left_at' => now()]);
    }

    /** @return array{mine: list<array>, open: list<array>} */
    public function index(Student $student): array
    {
        $this->syncCollege($student);
        $mine = GroupMember::query()->with('group')->where('student_id', $student->id)->whereNull('left_at')->get()
            ->filter(fn (GroupMember $m) => $m->group->active)->sortBy(fn ($m) => ['college' => 0, 'friends' => 1, 'open' => 2][$m->group->kind])->values();
        $counts = GroupMember::query()->whereIn('study_group_id', $mine->pluck('study_group_id'))->whereNull('left_at')->selectRaw('study_group_id, count(*) n')->groupBy('study_group_id')->pluck('n', 'study_group_id');
        $studying = GroupMember::query()->whereIn('study_group_id', $mine->pluck('study_group_id'))->whereNull('left_at')->where('studying_until', '>', now())
            ->selectRaw('study_group_id, count(*) n')->groupBy('study_group_id')->pluck('n', 'study_group_id');

        $profile = $student->profile;
        $open = ! self::setting('open_on') ? collect() : StudyGroup::query()->where('kind', 'open')->where('active', true)
            ->whereNotIn('id', $mine->pluck('study_group_id'))
            ->when($profile, fn ($q) => $q->where(fn ($q) => $q->where('exam_choice', $profile->exam_choice)->orWhere('exam_choice', 'both')->orWhereNull('exam_choice'))
                ->where(fn ($q) => $q->where('exam_year', $profile->exam_year)->orWhereNull('exam_year')))
            ->withCount(['members as size' => fn ($q) => $q->whereNull('left_at')])->orderByRaw('case when state = ? then 0 else 1 end', [$profile?->state])->orderBy('name')->limit(30)->get();

        $cheering = GroupPost::query()->whereIn('study_group_id', $mine->pluck('study_group_id'))->where('to_student_id', $student->id)
            ->where('created_at', '>=', self::week()->utc())->selectRaw('study_group_id, count(distinct student_id) n')->groupBy('study_group_id')->pluck('n', 'study_group_id');

        return [
            'mine' => $mine->map(fn (GroupMember $m) => ['id' => $m->group->id, 'kind' => $m->group->kind, 'name' => $m->group->name,
                'members' => (int) ($counts[$m->study_group_id] ?? 0), 'studying' => (int) ($studying[$m->study_group_id] ?? 0),
                'cheering' => (int) ($cheering[$m->study_group_id] ?? 0)])->all(),
            'open' => $open->map(fn (StudyGroup $g) => ['id' => $g->id, 'name' => $g->name, 'members' => $g->size, 'max' => (int) self::setting('open_max'), 'full' => $g->size >= self::setting('open_max')])->values()->all(),
            'presets' => self::PRESETS, 'cheers' => self::CHEERS, 'reasons' => self::REPORT_REASONS,
        ];
    }

    public function createFriends(Student $student, string $name): StudyGroup
    {
        if ($why = Screen::check($name, true)) {
            throw ValidationException::withMessages(['name' => $why]);
        }
        $owned = StudyGroup::query()->where('kind', 'friends')->where('owner_id', $student->id)->where('active', true)->count();
        if ($owned >= 3) {
            throw ValidationException::withMessages(['name' => 'You can start up to 3 friends groups.']);
        }
        $g = StudyGroup::query()->create(['kind' => 'friends', 'name' => trim($name), 'owner_id' => $student->id, 'code' => $this->newCode(),
            'exam_choice' => $student->profile?->exam_choice, 'goal_kind' => 'questions', 'goal' => 50]);
        GroupMember::query()->create(['study_group_id' => $g->id, 'student_id' => $student->id]);

        return $g;
    }

    private function newCode(): string
    {
        do {
            $c = 'GRP-'.implode('', array_map(fn () => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)], range(1, 4))).'-'
                .implode('', array_map(fn () => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)], range(1, 2)));
        } while (StudyGroup::query()->where('code', $c)->exists());

        return $c;
    }

    public static function looksLikeGroup(string $code): bool
    {
        return (bool) preg_match('/^GRP[\s-]?[A-Z0-9]{4}[\s-]?[A-Z0-9]{2}$/i', trim($code));
    }

    public function joinFriends(Student $student, string $code): StudyGroup
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code));
        $g = strlen($clean) === 9 ? StudyGroup::query()->where('kind', 'friends')->where('active', true)->where('code', 'GRP-'.substr($clean, 3, 4).'-'.substr($clean, 7, 2))->first() : null;
        if (! $g) {
            throw ValidationException::withMessages(['code' => 'That group code is not right. Ask your friend to send it again.']);
        }
        $this->add($g, $student, null, (int) self::setting('friends_max'));

        return $g;
    }

    public function joinOpen(Student $student, StudyGroup $g, string $nickname): StudyGroup
    {
        abort_unless($g->kind === 'open' && $g->active && self::setting('open_on'), 404);
        $nick = trim($nickname);
        if (mb_strlen($nick) < 3 || mb_strlen($nick) > 20 || ! preg_match('/^[\pL\pN _.-]+$/u', $nick)) {
            throw ValidationException::withMessages(['nickname' => 'Choose a nickname of 3 to 20 letters or numbers.']);
        }
        if ($why = Screen::check($nick, true)) {
            throw ValidationException::withMessages(['nickname' => $why]);
        }
        $first = mb_strtolower(trim(strtok((string) $student->name, ' ') ?: ''));
        if ($first !== '' && mb_strlen($first) >= 3 && str_contains(mb_strtolower($nick), $first)) {
            throw ValidationException::withMessages(['nickname' => 'Open groups use nicknames, not your real name. Pick something else.']);
        }
        if (GroupMember::query()->where('study_group_id', $g->id)->whereNull('left_at')->where('student_id', '!=', $student->id)->whereRaw('lower(nickname) = ?', [mb_strtolower($nick)])->exists()) {
            throw ValidationException::withMessages(['nickname' => 'Someone in this group already uses that nickname.']);
        }
        $this->add($g, $student, $nick, (int) self::setting('open_max'));

        return $g;
    }

    private function add(StudyGroup $g, Student $student, ?string $nickname, int $max): void
    {
        DB::transaction(function () use ($g, $student, $nickname, $max) {
            $m = GroupMember::query()->where('study_group_id', $g->id)->where('student_id', $student->id)->lockForUpdate()->first();
            if ($m?->hidden_at) {
                throw ValidationException::withMessages(['code' => 'You cannot rejoin this group for now.']);
            }
            if ($m && ! $m->left_at) {
                return;
            }
            if (GroupMember::query()->where('study_group_id', $g->id)->whereNull('left_at')->count() >= $max) {
                throw ValidationException::withMessages(['code' => 'This group is full.']);
            }
            GroupMember::query()->updateOrCreate(['study_group_id' => $g->id, 'student_id' => $student->id], ['nickname' => $nickname, 'left_at' => null]);
        });
    }

    public function member(StudyGroup $g, Student $student): GroupMember
    {
        $m = GroupMember::query()->where('study_group_id', $g->id)->where('student_id', $student->id)->whereNull('left_at')->first();
        abort_unless($m && $g->active, 404);

        return $m;
    }

    /** How a member is named to others: a nickname in open groups, a first name elsewhere. */
    public static function nameOf(StudyGroup $g, GroupMember $m): string
    {
        return $g->kind === 'open' ? ($m->nickname ?: 'Member') : (trim(strtok((string) $m->student?->name, ' ') ?: '') ?: 'Classmate');
    }

    /** @return list<int> students this student has blocked, or who blocked them */
    private function blocked(Student $student): array
    {
        return GroupBlock::query()->where('student_id', $student->id)->pluck('blocked_id')
            ->merge(GroupBlock::query()->where('blocked_id', $student->id)->pluck('student_id'))->unique()->values()->all();
    }

    public function show(Student $student, StudyGroup $g): array
    {
        if ($g->kind === 'college') {
            $this->syncCollege($student);
        }
        $me = $this->member($g, $student);
        $blocked = $this->blocked($student);
        $members = GroupMember::query()->with('student:id,name')->where('study_group_id', $g->id)->whereNull('left_at')->get();
        $visible = $members->filter(fn (GroupMember $m) => ! $m->hidden_at && ! in_array($m->student_id, $blocked, true));
        $names = $members->mapWithKeys(fn (GroupMember $m) => [$m->student_id => self::nameOf($g, $m)]);
        $posts = GroupPost::query()->with('question.pattern', 'flashcards')->withCount('cheers')->where('study_group_id', $g->id)->whereNull('post_id')->whereNull('to_student_id')->whereNull('hidden_at')
            ->whereNotIn('student_id', array_merge($blocked, $members->whereNotNull('hidden_at')->pluck('student_id')->all()))
            ->latest('id')->limit(40)->get();
        $myCheers = GroupPost::query()->where('student_id', $student->id)->whereIn('post_id', $posts->pluck('id'))->pluck('post_id')->all();

        // Learner promise: when a member's days go quiet, the group is nudged to cheer; the member sees only that the group is cheering.
        $quietDays = app(Faculty::class)->studyDays($visible->pluck('student_id')->all(), now()->subDays(Faculty::QUIET_DAYS));
        $cheeredThisWeek = GroupPost::query()->where('study_group_id', $g->id)->where('student_id', $student->id)->whereNotNull('to_student_id')
            ->where('created_at', '>=', self::week()->utc())->pluck('to_student_id')->all();
        $cheerFor = $visible->filter(fn (GroupMember $m) => $m->student_id !== $student->id && ($quietDays[$m->student_id] ?? 0) === 0
            && ! in_array($m->student_id, $cheeredThisWeek, true))->take(3)->map(fn (GroupMember $m) => ['id' => $m->student_id, 'name' => $names[$m->student_id]])->values()->all();
        $cheering = GroupPost::query()->where('study_group_id', $g->id)->where('to_student_id', $student->id)->where('created_at', '>=', self::week()->utc())
            ->whereNotIn('student_id', $blocked)->distinct()->count('student_id');

        return [
            'group' => ['id' => $g->id, 'kind' => $g->kind, 'name' => $g->name, 'code' => $g->kind === 'friends' ? $g->code : null,
                'owner' => $g->owner_id === $student->id, 'chat' => $this->chatAllowed($g), 'me' => self::nameOf($g, $me),
                'studying_now' => $me->studying_until?->isFuture() ?? false],
            'cheering' => $cheering,
            'cheer_for' => $cheerFor,
            'members' => $visible->map(fn (GroupMember $m) => ['id' => $m->student_id, 'name' => $names[$m->student_id], 'me' => $m->student_id === $student->id,
                'studying' => $m->studying_until?->isFuture() ?? false])->sortByDesc('studying')->values()->all(),
            'goal' => $this->goal($g, $members),
            'challenge' => $this->challengeSummary($g, $student),
            'posts' => $posts->map(fn (GroupPost $p) => [
                'id' => $p->id, 'kind' => $p->kind, 'by' => $names[$p->student_id] ?? 'Member', 'mine' => $p->student_id === $student->id, 'author_id' => $p->student_id,
                'text' => match ($p->kind) {
                    'preset' => self::PRESETS[$p->preset] ?? '',
                    'chat' => (string) $p->text,
                    default => $p->question ? 'Shared a question' : 'Shared a flashcard',
                },
                'question' => $p->question ? Practice::questionPayload($p->question) : null,
                'card' => $p->flashcards ? ($p->flashcards->body['cards'][$p->card ?? 0] ?? null) : null,
                'cheers' => $p->cheers_count, 'cheered' => in_array($p->id, $myCheers, true),
                'at' => $p->created_at->timezone('Asia/Kolkata')->format('d M, g:i a'),
            ])->all(),
        ];
    }

    /** The shared weekly goal and how far the group is (no one's own count). */
    private function goal(StudyGroup $g, Collection $members): array
    {
        $ids = $members->whereNull('hidden_at')->pluck('student_id')->all();
        $from = self::week()->utc();
        $kind = $g->goal_kind ?: 'questions';
        $target = $g->goal ?: max(20, 25 * count($ids));
        $done = $kind === 'minutes'
            ? (int) round(PracticeSession::query()->whereIn('student_id', $ids)->where('updated_at', '>=', $from)->sum('seconds') / 60)
            : PracticeAttempt::query()->whereIn('student_id', $ids)->where('created_at', '>=', $from)->where('skipped', false)->count()
                + GroupChallengeAnswer::query()->whereIn('student_id', $ids)->where('created_at', '>=', $from)->count();

        return ['kind' => $kind, 'target' => $target, 'done' => $done];
    }

    public function setGoal(Student $student, StudyGroup $g, string $kind, int $target): void
    {
        $this->member($g, $student);
        abort_unless($g->kind === 'friends' && $g->owner_id === $student->id, 403);
        $g->update(['goal_kind' => $kind, 'goal' => $target]);
    }

    public function studying(Student $student, StudyGroup $g, bool $on): void
    {
        $this->member($g, $student)->update(['studying_until' => $on ? now()->addMinutes(60) : null]);
    }

    public function post(Student $student, StudyGroup $g, array $d): GroupPost
    {
        $me = $this->member($g, $student);
        if ($me->hidden_at) {
            throw ValidationException::withMessages(['kind' => 'Your posts are paused in this group until our team has looked at a report.']);
        }
        if (GroupPost::query()->where('student_id', $student->id)->where('created_at', '>=', now()->subMinute())->count() >= 8) {
            throw ValidationException::withMessages(['kind' => 'Slow down a little, then try again.']);
        }
        $row = ['study_group_id' => $g->id, 'student_id' => $student->id, 'kind' => $d['kind']];
        switch ($d['kind']) {
            case 'preset':
                abort_unless(isset(self::PRESETS[$d['preset'] ?? '']), 422);
                $row['preset'] = $d['preset'];
                $row['question_id'] = isset($d['question_id']) ? Question::query()->whereKey($d['question_id'])->value('id') : null;
                break;
            case 'cheer':
                if (isset($d['member_id'])) { // a cheer for a member whose days went quiet
                    $to = (int) $d['member_id'];
                    abort_unless($to !== $student->id && GroupMember::query()->where('study_group_id', $g->id)->where('student_id', $to)->whereNull('left_at')->exists(), 404);
                    $existing = GroupPost::query()->where('study_group_id', $g->id)->where('student_id', $student->id)->where('to_student_id', $to)
                        ->where('created_at', '>=', self::week()->utc())->first();
                    if ($existing) {
                        return $existing;
                    }
                    $row['to_student_id'] = $to;
                    $row['preset'] = isset(self::CHEERS[$d['preset'] ?? '']) ? $d['preset'] : 'strong';
                    break;
                }
                $target = GroupPost::query()->where('study_group_id', $g->id)->whereNull('post_id')->findOrFail($d['post_id'] ?? 0);
                $existing = GroupPost::query()->where('post_id', $target->id)->where('student_id', $student->id)->first();
                if ($existing) {
                    return $existing;
                }
                $row['post_id'] = $target->id;
                $row['preset'] = isset(self::CHEERS[$d['preset'] ?? '']) ? $d['preset'] : 'clap';
                break;
            case 'share':
                $row['question_id'] = isset($d['question_id']) ? Question::query()->whereKey($d['question_id'])->value('id') : null;
                $set = isset($d['content_item_id']) ? ContentItem::query()->whereKey($d['content_item_id'])->where('type', 'flashcards')->first() : null;
                $row['content_item_id'] = $set && isset($set->body['cards'][(int) ($d['card'] ?? 0)]) ? $set->id : null;
                $row['card'] = $row['content_item_id'] ? (int) ($d['card'] ?? 0) : null;
                abort_unless($row['question_id'] || $row['content_item_id'], 422);
                break;
            case 'chat':
                abort_unless($this->chatAllowed($g), 403);
                $text = trim((string) ($d['text'] ?? ''));
                abort_if($text === '' || mb_strlen($text) > 300, 422);
                if ($why = Screen::check($text, true)) {
                    throw ValidationException::withMessages(['text' => $why]);
                }
                $row['text'] = $text;
                break;
            default:
                abort(422);
        }

        return GroupPost::query()->create($row);
    }

    /** Sprint 10F: free-text chat only in friends groups, only when HQ has switched it on. */
    public function chatAllowed(StudyGroup $g): bool
    {
        return $g->kind === 'friends' && (bool) self::setting('chat_on');
    }

    public function leave(Student $student, StudyGroup $g): void
    {
        $m = $this->member($g, $student);
        $m->update(['left_at' => now(), 'studying_until' => null]);
        if ($g->kind === 'friends' && $g->owner_id === $student->id) {
            $next = GroupMember::query()->where('study_group_id', $g->id)->whereNull('left_at')->whereNull('hidden_at')->orderBy('id')->value('student_id');
            $g->update($next ? ['owner_id' => $next] : ['active' => false]);
        }
    }

    public function block(Student $student, StudyGroup $g, int $otherId): void
    {
        $this->member($g, $student);
        abort_unless($otherId !== $student->id && GroupMember::query()->where('study_group_id', $g->id)->where('student_id', $otherId)->exists(), 404);
        GroupBlock::query()->firstOrCreate(['student_id' => $student->id, 'blocked_id' => $otherId]);
    }

    /** Reports a member or an item. Enough reports from different members hide it until HQ looks. */
    public function report(Student $student, StudyGroup $g, array $d): GroupReport
    {
        $this->member($g, $student);
        abort_unless(isset(self::REPORT_REASONS[$d['reason'] ?? '']), 422);
        $post = isset($d['post_id']) ? GroupPost::query()->where('study_group_id', $g->id)->findOrFail($d['post_id']) : null;
        $memberId = $post?->student_id ?? (int) ($d['member_id'] ?? 0);
        abort_unless($memberId && $memberId !== $student->id && GroupMember::query()->where('study_group_id', $g->id)->where('student_id', $memberId)->exists(), 404);
        $r = GroupReport::query()->firstOrCreate(['study_group_id' => $g->id, 'reporter_id' => $student->id, 'member_id' => $memberId, 'group_post_id' => $post?->id, 'status' => 'open'],
            ['reason' => $d['reason']]);

        $threshold = max(1, (int) self::setting('report_threshold'));
        if ($post && GroupReport::query()->where('group_post_id', $post->id)->where('status', 'open')->distinct()->count('reporter_id') >= min(2, $threshold)) {
            $post->update(['hidden_at' => now()]);
        }
        if (GroupReport::query()->where('study_group_id', $g->id)->where('member_id', $memberId)->where('status', 'open')->distinct()->count('reporter_id') >= $threshold) {
            GroupMember::query()->where('study_group_id', $g->id)->where('student_id', $memberId)->whereNull('hidden_at')->update(['hidden_at' => now()]);
        }
        AuditLog::record('group.report', $r, ['group_id' => $g->id, 'reason' => $d['reason']], 'student', $student->id);

        return $r;
    }

    /** The week's challenge: 10 single-answer questions at the group's level from the group's chapters. */
    public function challenge(Student $student, StudyGroup $g): array
    {
        $this->member($g, $student);
        $c = $this->currentChallenge($g);
        abort_unless($c, 404);
        $answered = GroupChallengeAnswer::query()->where('group_challenge_id', $c->id)->where('student_id', $student->id)->pluck('correct', 'question_id');
        $questions = Question::query()->with('pattern')->whereIn('id', $c->question_ids)->get()->sortBy(fn ($q) => array_search($q->id, $c->question_ids, true))->values();

        return ['level' => $c->level, 'questions' => $questions->map(fn (Question $q) => Practice::questionPayload($q) + ['answered' => isset($answered[$q->id])])->all(),
            'summary' => $this->challengeSummary($g, $student)];
    }

    public function answerChallenge(Student $student, StudyGroup $g, int $questionId, mixed $answer): array
    {
        $this->member($g, $student);
        $c = $this->currentChallenge($g);
        abort_unless($c && in_array($questionId, $c->question_ids, true), 404);
        $q = Question::query()->findOrFail($questionId);
        $existing = GroupChallengeAnswer::query()->where('group_challenge_id', $c->id)->where('student_id', $student->id)->where('question_id', $q->id)->first();
        $a = $existing ?? GroupChallengeAnswer::query()->create(['group_challenge_id' => $c->id, 'student_id' => $student->id, 'question_id' => $q->id,
            'correct' => DiagnosticEngine::isCorrect($q, $answer)]);

        return ['correct' => $a->correct, 'feedback' => Practice::feedback($q, (array) $answer), 'summary' => $this->challengeSummary($g, $student)];
    }

    private function currentChallenge(StudyGroup $g): ?GroupChallenge
    {
        $week = self::week()->toDateString();
        $c = GroupChallenge::query()->where('study_group_id', $g->id)->whereDate('week_of', $week)->first();
        if ($c) {
            return $c;
        }
        $ids = GroupMember::query()->where('study_group_id', $g->id)->whereNull('left_at')->pluck('student_id');
        $level = (int) round((float) (PracticeSession::query()->whereIn('student_id', $ids)->where('updated_at', '>=', now()->subDays(14))->avg('level') ?: 2));
        // Toughness rises with correct answers: a strong group result last week steps the level up, a hard week steps it down.
        $last = GroupChallenge::query()->where('study_group_id', $g->id)->whereDate('week_of', self::week()->subWeek()->toDateString())->first();
        if ($last) {
            $answers = GroupChallengeAnswer::query()->where('group_challenge_id', $last->id)->get(['correct']);
            $pct = $answers->count() ? $answers->where('correct', true)->count() / $answers->count() : null;
            $level = $pct === null ? $last->level : ($pct >= 0.75 ? $last->level + 1 : ($pct < 0.4 ? $last->level - 1 : max($level, $last->level)));
        }
        $level = Levels::clamp($level);
        $topicIds = Topic::query()->whereIn('unit_id', $this->unitIds($g))->pluck('id');
        $pick = Question::query()->whereIn('topic_id', $topicIds)->where('status', 'approved')->where('answer_type', 'single')
            ->whereBetween('level', [$level, min(Levels::MAX, $level + 1)])->inRandomOrder()->limit(10)->pluck('id');
        if ($pick->count() < 10) {
            $pick = $pick->merge(Question::query()->whereIn('topic_id', $topicIds)->where('status', 'approved')->where('answer_type', 'single')->whereNotIn('id', $pick)->inRandomOrder()->limit(10 - $pick->count())->pluck('id'));
        }
        if ($pick->isEmpty()) {
            return null;
        }

        return GroupChallenge::query()->firstOrCreate(['study_group_id' => $g->id, 'week_of' => $week], ['level' => $level, 'question_ids' => $pick->map(fn ($i) => (int) $i)->values()->all()]);
    }

    /** @return list<int> */
    private function unitIds(StudyGroup $g): array
    {
        $codes = match ($g->exam_choice) {
            'jee' => ['jee-main', 'jee-advanced'], 'both' => ['neet-ug', 'jee-main', 'jee-advanced'], default => ['neet-ug'],
        };
        $subjects = Subject::query()->whereIn('exam_id', Exam::query()->whereIn('code', $codes)->pluck('id'))
            ->when($g->subject, fn ($q) => $q->where('name', $g->subject))->pluck('id');

        return Unit::query()->whereIn('subject_id', $subjects)->pluck('id')->all();
    }

    /** "The group got 72% right, up from 64%": never who scored what. */
    private function challengeSummary(StudyGroup $g, Student $student): ?array
    {
        $this_ = GroupChallenge::query()->where('study_group_id', $g->id)->whereDate('week_of', self::week()->toDateString())->first();
        $last = GroupChallenge::query()->where('study_group_id', $g->id)->whereDate('week_of', self::week()->subWeek()->toDateString())->first();
        $pct = function (?GroupChallenge $c): ?int {
            if (! $c) {
                return null;
            }
            $all = GroupChallengeAnswer::query()->where('group_challenge_id', $c->id)->get(['correct']);

            return $all->count() ? (int) round(100 * $all->where('correct', true)->count() / $all->count()) : null;
        };

        return [
            'pct' => $pct($this_), 'last_pct' => $pct($last),
            'people' => $this_ ? GroupChallengeAnswer::query()->where('group_challenge_id', $this_->id)->distinct()->count('student_id') : 0,
            'my_answered' => $this_ ? GroupChallengeAnswer::query()->where('group_challenge_id', $this_->id)->where('student_id', $student->id)->count() : 0,
            'size' => $this_ ? count($this_->question_ids) : 10,
        ];
    }
}
