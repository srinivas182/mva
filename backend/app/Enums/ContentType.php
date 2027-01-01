<?php

namespace App\Enums;

/** Items of a topic pack. Lessons are shared by every exam linked to the same topic group. */
enum ContentType: string
{
    case Notes = 'notes';
    case KeyFormulas = 'key_formulas';
    case Flashcards = 'flashcards';
    case Tips = 'tips';
    case Traps = 'traps';
    case ExaminerCard = 'examiner_card';
    case LessonScript = 'lesson_script';
    case MindMap = 'mind_map'; // Sprint 28D

    public function label(): string
    {
        return match ($this) {
            self::Notes => 'Notes',
            self::KeyFormulas => 'Key formulas',
            self::Flashcards => 'Flashcards',
            self::Tips => 'Tips',
            self::Traps => 'Traps',
            self::ExaminerCard => 'Examiner card',
            self::LessonScript => 'Lesson script and scene plan',
            self::MindMap => 'Mind map',
        };
    }
}
