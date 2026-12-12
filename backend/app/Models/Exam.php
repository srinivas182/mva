<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * An exam MVA prepares students for (NEET UG, JEE Main, JEE Advanced). Marking scheme, paper
 * layout and allowed answer types live in settings so HQ can change them without code.
 */
class Exam extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'name', 'description', 'settings', 'is_active'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'is_active' => 'boolean'];
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class)->orderBy('position');
    }

    public function units(): HasManyThrough
    {
        return $this->hasManyThrough(Unit::class, Subject::class);
    }

    public function syllabusImports(): HasMany
    {
        return $this->hasMany(SyllabusImport::class)->latest('id');
    }

    public function pastPapers(): HasMany
    {
        return $this->hasMany(PastPaper::class)->orderByDesc('year');
    }

    /** @return list<string> */
    public function answerTypes(): array
    {
        return $this->settings['answer_types'] ?? ['single'];
    }

    public function hasCurriculum(): bool
    {
        return $this->subjects()->exists();
    }
}
