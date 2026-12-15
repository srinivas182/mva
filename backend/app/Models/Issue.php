<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 15A: one problem, however many times it happened (grouped by fingerprint). */
class Issue extends Model
{
    protected $fillable = ['fingerprint', 'source', 'kind', 'title', 'detail', 'context', 'count', 'first_seen_at', 'last_seen_at', 'release', 'resolved_at', 'resolved_by', 'sent_at', 'sentry_event_id'];

    protected function casts(): array
    {
        return ['context' => 'array', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'resolved_at' => 'datetime', 'sent_at' => 'datetime'];
    }
}
