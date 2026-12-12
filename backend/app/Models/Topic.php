<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Topic extends Model
{
    protected $fillable = ['unit_id', 'topic_group_id', 'title', 'position'];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TopicGroup::class, 'topic_group_id');
    }

    public function patterns(): HasMany
    {
        return $this->hasMany(Pattern::class)->orderBy('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function pastQuestions(): HasMany
    {
        return $this->hasMany(PastQuestion::class);
    }

    public function generationRuns(): HasMany
    {
        return $this->hasMany(GenerationRun::class)->latest('id');
    }

    /** Loads unit → subject → exam and returns the exam. */
    public function exam(): Exam
    {
        $this->loadMissing('unit.subject.exam');

        return $this->unit->subject->exam;
    }

    /** Context sent to the AI service for anything generated for this topic. */
    public function aiContext(): array
    {
        $this->loadMissing('unit.subject.exam');
        $exam = $this->unit->subject->exam;

        return [
            'exam_code' => $exam->code,
            'exam_name' => $exam->name,
            'subject' => $this->unit->subject->name,
            'unit' => $this->unit->title,
            'unit_text' => (string) $this->unit->syllabus_text,
            'topic' => $this->title,
            'answer_types' => $exam->answerTypes(),
        ];
    }
}
