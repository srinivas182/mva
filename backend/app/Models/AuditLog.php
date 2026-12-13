<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Append-only record of sign-ins, device changes and consent events. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_type', 'actor_id', 'action', 'subject_type', 'subject_id', 'meta', 'ip'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public static function record(string $action, ?Model $subject = null, array $meta = [], string $actorType = 'system', ?int $actorId = null): self
    {
        return static::create([
            'actor_type' => $actorType, 'actor_id' => $actorId, 'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null, 'subject_id' => $subject?->getKey(),
            'meta' => $meta ?: null, 'ip' => request()?->ip(),
        ]);
    }
}
