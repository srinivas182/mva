<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sprint 14B: one printed answer sheet for one student and one paper. */
class OmrSheet extends Model
{
    protected $fillable = ['code', 'student_id', 'test_attempt_id', 'batch_test_id', 'questions', 'status', 'read', 'photo_path', 'read_at'];

    protected function casts(): array
    {
        return ['read' => 'array', 'read_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TestAttempt::class, 'test_attempt_id');
    }

    public function batchTest(): BelongsTo
    {
        return $this->belongsTo(BatchTest::class);
    }

    /** A fresh code for the sheet's strip (20 bits, never reused). */
    public static function newCode(): int
    {
        do {
            $code = random_int(1, 1_048_575);
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }
}
