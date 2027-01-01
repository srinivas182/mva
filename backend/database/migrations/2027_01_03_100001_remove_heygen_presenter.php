<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 27: HeyGen is no longer used (no avatars, decided 25 Dec 2026; subscription cancelled
 * 1 Jan 2027). Deletes the stored HeyGen key and presenter settings, and the avatar fields and
 * presenter rate left in settings. Nothing to restore on rollback: the key is gone on purpose.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('integrations')->where('kind', 'avatar')->delete();

        $strip = function (string $key, callable $change) {
            $row = DB::table('app_settings')->where('key', $key)->first();
            if (! $row) {
                return;
            }
            $value = json_decode((string) $row->value, true); // stored as {"v": …} (AppSetting)
            if (! is_array($value) || ! is_array($value['v'] ?? null)) {
                return;
            }
            DB::table('app_settings')->where('key', $key)->update(['value' => json_encode(['v' => $change($value['v'])])]);
        };
        $strip('rates', fn (array $v) => array_diff_key($v, ['presenter_per_minute' => 1]));
        $strip('gate1.rates', fn (array $v) => array_diff_key($v, ['presenter_per_minute' => 1]));
        $strip('teachers.media', fn (array $v) => array_map(fn ($t) => is_array($t) ? array_diff_key($t, ['avatar_id' => 1, 'heygen_voice_id' => 1]) : $t, $v));
    }

    public function down(): void {}
};
