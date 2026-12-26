<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Simple HQ settings (key → JSON value). */
class AppSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    /**
     * Sprint 25A (load test): one request read the same settings up to 139 times. Values are kept
     * for 10 seconds in this process and dropped at once on put, so a change shows at once here
     * and within seconds on other servers and workers.
     */
    private static array $memo = [];

    public const MEMO_SECONDS = 10;

    public static function get(string $key, mixed $default = null): mixed
    {
        $hit = self::$memo[$key] ?? null;
        if ($hit === null || $hit[1] < microtime(true)) {
            $row = static::find($key);
            $hit = self::$memo[$key] = [$row ? ['v' => $row->value['v'] ?? null] : null, microtime(true) + self::MEMO_SECONDS];
        }

        return $hit[0] === null ? $default : ($hit[0]['v'] ?? $default);
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => ['v' => $value]]);
        unset(self::$memo[$key]);
    }

    /** Tests and long jobs can start fresh. */
    public static function forgetMemo(): void
    {
        self::$memo = [];
    }
}
