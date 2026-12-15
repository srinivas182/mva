<?php

namespace App\Enums;

/** Lifecycle of generated content. Only approved content can ever reach students. */
enum ReviewStatus: string
{
    case InReview = 'in_review';
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    // Sprint 13: a contributor's question being checked or waiting for HQ; never shown to students.
    case Contributed = 'contributed';

    public function label(): string
    {
        return match ($this) {
            self::InReview => 'In review',
            self::ChangesRequested => 'Changes requested',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Contributed => 'Contributed (waiting for HQ)',
        };
    }
}
