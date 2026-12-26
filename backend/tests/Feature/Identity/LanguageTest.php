<?php

namespace Tests\Feature\Identity;

use App\Models\AppSetting;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Services\Languages\Languages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 24A: the student's language is kept, and server text follows the app's language. */
class LanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_language_is_saved_and_server_text_follows_the_header(): void
    {
        $s = Student::create(['phone' => '+919811111111', 'consent_state' => 'granted', 'name' => 'Asha']);
        StudentProfile::create(['student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()]);
        Sanctum::actingAs($s, ['study']);

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('student.language', 'en');
        $this->putJson('/api/v1/me/language', ['language' => 'kn'])->assertOk()->assertJson(['language' => 'kn']);
        $this->putJson('/api/v1/me/language', ['language' => 'te'])->assertStatus(422); // not added by HQ yet
        $this->getJson('/api/v1/me')->assertJsonPath('student.language', 'kn');

        $this->assertSame('kn', Languages::fromHeader('kn-IN,kn;q=0.9,en;q=0.8'));
        $this->assertNull(Languages::fromHeader('fr'));
        AppSetting::put('languages.extra', [['code' => 'te', 'name' => 'తెలుగు', 'published' => true], ['code' => 'ta', 'name' => 'தமிழ்', 'published' => false]]);
        $this->assertSame(['en', 'kn', 'te'], array_keys(Languages::available()));

        // A Kannada request gets Kannada where a server string exists, English otherwise.
        $this->withHeader('Accept-Language', 'kn')->getJson('/api/v1/health');
        $this->assertSame('kn', app()->getLocale());
    }
}
