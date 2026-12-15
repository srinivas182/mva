<?php

namespace App\Enums;

/** Portal roles used from Sprint 1. Sprint 3 replaces this with full roles and permissions. */
enum PortalRole: string
{
    case HqAdmin = 'hq_admin';
    case SubjectExpert = 'subject_expert';
    case PartnerOwner = 'partner_owner'; // Sprint 9B: runs a partner's account, sees money
    case PartnerStaff = 'partner_staff'; // Sprint 9B: a partner's counsellor or teacher; sees students, not money
    case Faculty = 'faculty'; // Sprint 10A: a college's lecturer; sees the learning of students in their batches
    case Mentor = 'mentor'; // Sprint 10A: a college's (or, Sprint 10F, MVA's own) mentor for a caseload of students
    case Counsellor = 'counsellor'; // Sprint 12C: a qualified counsellor empanelled and checked by MVA

    public function label(): string
    {
        return match ($this) {
            self::HqAdmin => 'HQ admin',
            self::SubjectExpert => 'Subject expert',
            self::PartnerOwner => 'Partner owner',
            self::PartnerStaff => 'Partner staff',
            self::Faculty => 'Lecturer',
            self::Mentor => 'Mentor',
            self::Counsellor => 'Counsellor',
        };
    }

    public function isPartner(): bool
    {
        return $this === self::PartnerOwner || $this === self::PartnerStaff;
    }

    /** College people who teach or mentor (Sprint 10). */
    public function isCollege(): bool
    {
        return $this === self::Faculty || $this === self::Mentor;
    }

    /** @return list<self> the roles HQ manages under HQ → Team */
    public static function hq(): array
    {
        return [self::HqAdmin, self::SubjectExpert];
    }
}
