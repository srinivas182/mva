<?php

namespace App\Services\Wellbeing;

use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 12C/D: a masked phone call through Exotel. Exotel rings the counsellor first, then connects
 * the student, showing only the ExoPhone to both. Without the integration the portal falls back to
 * showing the number to the counsellor (logged).
 */
class Calls
{
    private function integration(): ?Integration
    {
        return Integration::query()->where('kind', Integration::KIND_CALLS)->where('is_active', true)->first();
    }

    public function connected(): bool
    {
        $i = $this->integration();

        return $i && ! empty($i->credentials['api_key']) && ! empty($i->credentials['api_token']) && ! empty($i->settings['account_sid']) && ! empty($i->settings['caller_id']);
    }

    /** @return string Exotel's call SID */
    public function connect(string $counsellorPhone, string $studentPhone): string
    {
        $i = $this->integration();
        abort_unless($i && $this->connected(), 409);
        $sub = trim((string) ($i->settings['subdomain'] ?? 'api.exotel.com')) ?: 'api.exotel.com';
        $local = fn (string $p) => '0'.substr(preg_replace('/\D/', '', $p), -10);
        $r = Http::withBasicAuth((string) $i->credentials['api_key'], (string) $i->credentials['api_token'])->asForm()->acceptJson()->timeout(15)
            ->post("https://{$sub}/v1/Accounts/{$i->settings['account_sid']}/Calls/connect.json", [
                'From' => $local($counsellorPhone), 'To' => $local($studentPhone), 'CallerId' => $i->settings['caller_id'], 'Record' => 'false',
            ]);
        if (! $r->successful()) {
            throw ValidationException::withMessages(['call' => 'The call could not be connected. Try again, or call Tele-MANAS 14416 with the student if it is urgent.']);
        }

        return (string) $r->json('Call.Sid');
    }
}
