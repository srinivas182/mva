<?php

namespace App\Services\Security;

use App\Enums\PortalRole;
use App\Models\AppSetting;
use App\Models\Backup;
use App\Models\Integration;
use App\Models\StaffPasskey;
use App\Models\User;
use App\Services\Partners\Payouts;

/**
 * Sprint 26: the list on HQ → Security of every protection, whether it is on, and what to do if not.
 * Later parts of Sprint 26 add their own rows and settings here.
 */
class Protections
{
    public function __construct(private readonly BotCheck $bots) {}

    /** @return list<array{key: string, title: string, state: string, message: string}> */
    public function all(): array
    {
        $rows = [
            $this->row('code_limits', 'Sign-in code limits', 'on', 'Per number (5 an hour, 10 a day), per network and a nationwide daily ceiling. Only Indian mobile numbers get codes.'),
            $this->bots->turnstileOn()
                ? $this->row('turnstile', 'Human check on the web', 'on', 'Cloudflare Turnstile checks web sign-ins and website forms.')
                : $this->row('turnstile', 'Human check on the web', 'setup', 'Connect Cloudflare Turnstile (free) in HQ → Integrations.'),
            $this->bots->integrityOn()
                ? $this->row('integrity', 'Genuine app check (Android)', 'on', 'Codes go only to the MVA app installed from Google Play.')
                : $this->row('integrity', 'Genuine app check (Android)', Integration::active(BotCheck::KIND_INTEGRITY) ? 'off' : 'setup',
                    Integration::active(BotCheck::KIND_INTEGRITY) ? 'Connected. Switch it on below once the Play build with it is live.' : 'Connect Google Play Integrity (free) in HQ → Integrations.'),
            $this->passkeys(),
            $this->uploads(),
            $this->backups(),
            $this->row('ai', 'AI teacher guardrails', 'on', 'No AI help during a scored test; a daily AI limit of ₹'.AiGuard::dailyCapInr().' per student; attempts to override the teacher are refused; phone numbers, emails, Aadhaar, PAN and UPI IDs are removed before a question leaves MVA; outside links are removed from answers.'),
            $this->row('payout_hold', 'Payout safety wait', 'on', 'Payouts wait '.Payouts::settings()['payout_hold_hours'].' hours after a partner changes bank, UPI or PAN details; the partner is told by WhatsApp and email and HQ is alerted. Payouts are checked again at the moment of paying.'),
            $this->row('staff_lock', 'Staff sign-in protection', 'on', 'Two-step sign-in, a lock after 10 wrong passwords in 15 minutes from any network, and an email on sign-in from a new browser.'),
        ];

        return $rows;
    }

    public function settings(): array
    {
        return [
            'passkeys_required_hq' => (bool) AppSetting::get('security.passkeys_required_hq', false),
            'payout_hold_hours' => (int) Payouts::settings()['payout_hold_hours'],
            'ai_daily_inr' => AiGuard::dailyCapInr(),
        ];
    }

    public function rules(): array
    {
        return ['passkeys_required_hq' => ['sometimes', 'boolean'], 'payout_hold_hours' => ['sometimes', 'integer', 'min:24', 'max:720'], 'ai_daily_inr' => ['sometimes', 'numeric', 'min:0', 'max:1000']];
    }

    public function save(array $data): void
    {
        if (array_key_exists('passkeys_required_hq', $data)) {
            AppSetting::put('security.passkeys_required_hq', (bool) $data['passkeys_required_hq']);
        }
        if (array_key_exists('ai_daily_inr', $data)) {
            AppSetting::put('security.ai_daily_inr', (float) $data['ai_daily_inr']);
        }
        if (array_key_exists('payout_hold_hours', $data)) {
            AppSetting::put('payouts.settings', ['payout_hold_hours' => (int) $data['payout_hold_hours']] + (array) AppSetting::get('payouts.settings', []));
        }
    }

    /** Sprint 26D: encrypted, off-site, tested backups. */
    private function backups(): array
    {
        $enc = (string) config('filesystems.backup_key') !== '';
        $off = (string) config('filesystems.backup_offsite_disk') !== '';
        $last = Backup::query()->whereNotNull('verified_at')->latest('verified_at')->first();
        $drill = $last ? ($last->verify_ok ? 'last restore drill passed '.$last->verified_at->diffForHumans() : 'the last restore drill FAILED: see HQ → System health') : 'no restore drill yet';
        $state = $enc && $off && $last?->verify_ok ? 'on' : ($last && ! $last->verify_ok ? 'down' : 'setup');

        return $this->row('backups', 'Backups', $state, ($enc ? 'Encrypted with their own key' : 'Not encrypted yet (set BACKUP_KEY)').'; '
            .($off ? 'copied off-site where they cannot be deleted' : 'no off-site copy yet (set BACKUP_OFFSITE_DISK)')."; {$drill}.");
    }

    /** Sprint 26C: malware scanning of uploads. */
    private function uploads(): array
    {
        $scanner = app(MalwareScanner::class);
        if (! $scanner->enabled()) {
            return $this->row('uploads', 'Malware scan of uploads', 'setup', 'Set CLAMAV_ENABLED=true and run the clamav service (docker-compose.prod.yml). Until then uploads are only checked for type and size.');
        }

        return $scanner->ping()
            ? $this->row('uploads', 'Malware scan of uploads', 'on', 'Every uploaded file is scanned by ClamAV before it is stored; infected files are refused and HQ is alerted.')
            : $this->row('uploads', 'Malware scan of uploads', 'down', 'The scanner is not answering, so uploads are paused. Check the clamav container.');
    }

    /** Sprint 26B: how many HQ admins sign in with a phishing-proof passkey. */
    private function passkeys(): array
    {
        $admins = User::query()->where('role', PortalRole::HqAdmin)->pluck('id');
        $with = StaffPasskey::query()->whereIn('user_id', $admins)->distinct()->count('user_id');
        $total = $admins->count();
        $on = (bool) AppSetting::get('security.passkeys_required_hq', false);

        return $this->row('passkeys', 'Passkeys for HQ', $with === $total && $total > 0 ? ($on ? 'on' : 'off') : 'setup',
            "{$with} of {$total} HQ admins have a passkey (Settings → Passkeys). ".($on ? 'HQ admins with a passkey must use it.' : 'Switch on "HQ admins must use their passkey" once everyone has one.'));
    }

    private function row(string $key, string $title, string $state, string $message): array
    {
        return compact('key', 'title', 'state', 'message');
    }
}
