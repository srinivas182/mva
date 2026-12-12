<?php

namespace App\Enums;

/** Portal roles used from Sprint 1. Sprint 3 replaces this with full roles and permissions. */
enum PortalRole: string
{
    case HqAdmin = 'hq_admin';
    case SubjectExpert = 'subject_expert';

    public function label(): string
    {
        return match ($this) {
            self::HqAdmin => 'HQ admin',
            self::SubjectExpert => 'Subject expert',
        };
    }
}
