<?php

namespace Database\Seeders;

use App\Models\Exam;
use Illuminate\Database\Seeder;

/**
 * Launch exams. Settings are starting values HQ can change; marking schemes must be checked
 * against each year's official information bulletin.
 */
class ExamSeeder extends Seeder
{
    public function run(): void
    {
        $exams = [
            ['code' => 'neet-ug', 'name' => 'NEET UG', 'description' => 'National Eligibility cum Entrance Test (UG) — Physics, Chemistry, Biology.',
                'settings' => ['answer_types' => ['single'], 'marking' => ['correct' => 4, 'wrong' => -1]]],
            ['code' => 'jee-main', 'name' => 'JEE Main', 'description' => 'JEE Main Paper 1 (B.E./B.Tech.) — Mathematics, Physics, Chemistry.',
                'settings' => ['answer_types' => ['single', 'numerical'], 'marking' => ['correct' => 4, 'wrong' => -1]]],
            ['code' => 'jee-advanced', 'name' => 'JEE Advanced', 'description' => 'JEE Advanced — Mathematics, Physics, Chemistry; marking varies by question type each year.',
                'settings' => ['answer_types' => ['single', 'multiple', 'numerical', 'integer'], 'marking' => ['correct' => null, 'wrong' => null]]],
        ];
        foreach ($exams as $exam) {
            Exam::updateOrCreate(['code' => $exam['code']], $exam);
        }
    }
}
