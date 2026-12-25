<?php

namespace App\Support;

use App\Models\Student;

/**
 * Sprint 19F: the depth ladder (agreed with Srini, 25 Dec 2026). Seven levels for every topic, from
 * recall to the toughest JEE Advanced ideas. NEET's toughest questions sit at L5, so for a NEET-only
 * student L6–L7 are "beyond NEET" stretch: open to try, never counted against NEET readiness.
 */
final class Levels
{
    public const MAX = 7;

    /** The top level each exam needs. */
    public const NEET_TOP = 5;

    public const JEE_TOP = 7;

    public const NAMES = [
        1 => 'Recall',
        2 => 'Apply',
        3 => 'Exam standard',
        4 => 'Tough',
        5 => 'Toughest NEET',
        6 => 'JEE Main toughest',
        7 => 'JEE Advanced',
    ];

    /** The level the student's exam path needs: 7 if any JEE track, else 5. */
    public static function topFor(?Student $student): int
    {
        $tracks = $student?->profile?->tracks() ?? [];

        return in_array('jee', $tracks, true) ? self::JEE_TOP : self::NEET_TOP;
    }

    public static function clamp(int $level): int
    {
        return max(1, min(self::MAX, $level));
    }
}
