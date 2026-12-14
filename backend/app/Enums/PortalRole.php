<?php

namespace App\Enums;

/** Portal roles used from Sprint 1. Sprint 3 replaces this with full roles and permissions. */
enum PortalRole: string
{
    case HqAdmin = 'hq_admin';
    case SubjectExpert = 'subject_expert';
    case PartnerOwner = 'partner_owner'; // Sprint 9B: runs a partner's account, sees money
    case PartnerStaff = 'partner_staff'; // Sprint 9B: a partner's counsellor or teacher; sees students, not money

    public function label(): string
    {
        return match ($this) {
            self::HqAdmin => 'HQ admin',
            self::SubjectExpert => 'Subject expert',
            self::PartnerOwner => 'Partner owner',
            self::PartnerStaff => 'Partner staff',
        };
    }

    public function isPartner(): bool
    {
        return $this === self::PartnerOwner || $this === self::PartnerStaff;
    }

    /** @return list<self> the roles HQ manages under HQ → Team */
    public static function hq(): array
    {
        return [self::HqAdmin, self::SubjectExpert];
    }
}
