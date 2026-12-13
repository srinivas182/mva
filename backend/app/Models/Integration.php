<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A connected outside service chosen by HQ (voice, avatar …). Credentials are encrypted at
 * rest and never sent to the browser.
 */
class Integration extends Model
{
    public const KIND_VOICE = 'voice';

    public const KIND_AVATAR = 'avatar';

    public const KIND_VIDEO_HOST = 'video_host';

    protected $fillable = [
        'kind', 'provider', 'credentials', 'settings', 'is_active', 'last_checked_at', 'last_check_ok',
        'last_check_message', 'updated_by',
    ];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'is_active' => 'boolean',
            'last_check_ok' => 'boolean',
            'last_checked_at' => 'datetime',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function active(string $kind): ?self
    {
        return static::query()->where('kind', $kind)->where('is_active', true)->first();
    }

    /** Masked key for display, e.g. "••••3f9a". */
    public function maskedKey(): ?string
    {
        $key = $this->credentials['api_key'] ?? null;

        return $key ? '••••'.mb_substr($key, -4) : null;
    }
}
