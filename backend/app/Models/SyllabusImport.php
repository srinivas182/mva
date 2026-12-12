<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An uploaded syllabus PDF and its parsed draft tree. HQ edits the draft and confirms it;
 * confirming creates the exam's subjects, units and topics.
 */
class SyllabusImport extends Model
{
    public const STATUS_UPLOADED = 'uploaded';

    public const STATUS_PARSED = 'parsed';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'exam_id', 'original_name', 'file_path', 'status', 'style', 'title', 'tree', 'warnings',
        'removed_lines', 'error', 'uploaded_by', 'confirmed_by', 'confirmed_at',
    ];

    protected function casts(): array
    {
        return ['tree' => 'array', 'warnings' => 'array', 'confirmed_at' => 'datetime'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function isEditable(): bool
    {
        return $this->status === self::STATUS_PARSED;
    }
}
