<?php

namespace App\Services\Contributions;

use App\Models\AppSetting;
use App\Models\ContributionItem;
use App\Models\ContributorProfile;
use App\Models\User;

/**
 * Sprint 13 rules, all HQ settings (decisions 15 Dec 2026):
 * - who contributes: MVA subject experts and partner college lecturers (lecturers can be switched off);
 * - the wanted board asks for `target_per_cell` live questions per question type and level;
 * - a contributor's first `trust_after` approved items always wait for HQ; after that, an item that
 *   passes every check goes live at once (like generated content) while HQ still approves it;
 * - an optional honorarium per approved item, by kind (0 = credit only);
 * - answer signals need `signals_min_answers` answers before they say anything about a question.
 */
class Contributing
{
    public const DEFAULTS = [
        'lecturers' => true,
        'target_per_cell' => 3,
        'trust_after' => 10,
        'honorarium_question' => 0,
        'honorarium_note' => 0,
        'honorarium_past_paper' => 0,
        'honorarium_model' => 0,
        'signals_min_answers' => 30,
    ];

    public static function settings(): array
    {
        $saved = (array) AppSetting::get('contrib.settings', []);
        $out = [];
        foreach (self::DEFAULTS as $k => $default) {
            $value = $saved[$k] ?? $default;
            $out[$k] = is_bool($default) ? (bool) $value : (is_int($default) ? (int) $value : (float) $value);
        }

        return $out;
    }

    public static function save(array $values): array
    {
        AppSetting::put('contrib.settings', array_intersect_key($values, self::DEFAULTS) + self::settings());

        return self::settings();
    }

    /** Subject experts and HQ always; partner college lecturers unless HQ switched them off. */
    public static function canContribute(User $user): bool
    {
        if (! ($user->isHqAdmin() || $user->isSubjectExpert() || ($user->isFaculty() && $user->partner?->active && self::settings()['lecturers']))) {
            return false;
        }

        return ! ContributorProfile::query()->where('user_id', $user->id)->where('paused', true)->exists();
    }

    /** Subjects the contributor works in (experts: their subjects; others: all). */
    public static function subjects(User $user): ?array
    {
        return $user->isSubjectExpert() ? array_values($user->expert_subjects ?? []) : null;
    }

    public static function trusted(User $user): bool
    {
        return ContributionItem::query()->where('user_id', $user->id)->where('status', 'approved')->count() >= self::settings()['trust_after'];
    }

    /** @var array<int, ?string> */
    private static array $credits = [];

    /** The credit students see under a contributed question's solution, when the contributor chose to show it. */
    public static function publicCredit(?int $userId): ?string
    {
        if (! $userId) {
            return null;
        }

        return self::$credits[$userId] ??= ContributorProfile::query()->where('user_id', $userId)->where('public_credit', true)->value('credit_name');
    }

    public static function forgetCredits(): void
    {
        self::$credits = [];
    }

    public static function honorarium(string $kind): float
    {
        return (float) (self::settings()['honorarium_'.$kind] ?? 0);
    }
}
