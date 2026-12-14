<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sprint 10A: a class at a college, for example "12 Science A · NEET". */
class Batch extends Model
{
    protected $fillable = ['partner_id', 'name', 'exam_choice', 'exam_year', 'code', 'active', 'created_by'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function faculty(): HasMany
    {
        return $this->hasMany(BatchFaculty::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(BatchStudent::class);
    }

    /** @return list<int> students in the batch who agreed (lecturers see only these) */
    public function activeStudentIds(): array
    {
        return $this->members()->where('status', 'active')->whereNotNull('student_id')->pluck('student_id')->all();
    }
}
