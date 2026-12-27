<?php

namespace App\Services\Security;

use App\Models\Integration;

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
            $this->row('staff_lock', 'Staff sign-in protection', 'on', 'Two-step sign-in, a lock after 10 wrong passwords in 15 minutes from any network, and an email on sign-in from a new browser.'),
        ];

        return $rows;
    }

    public function settings(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [];
    }

    public function save(array $data): void {}

    private function row(string $key, string $title, string $state, string $message): array
    {
        return compact('key', 'title', 'state', 'message');
    }
}
