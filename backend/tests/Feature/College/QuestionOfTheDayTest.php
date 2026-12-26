<?php

namespace Tests\Feature\College;

use App\Models\AppSetting;
use App\Models\BatchQuestion;
use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Models\WhatsappState;
use App\Services\College\QuestionOfTheDay;
use App\Services\Messaging\StudentWhatsapp;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 23A: the lecturer's question of the day (app and WhatsApp) and the WhatsApp practice route. */
class QuestionOfTheDayTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
    }

    private function inbound(string $from, string $text)
    {
        $body = json_encode(['entry' => [['changes' => [['value' => ['messages' => [['from' => ltrim($from, '+'), 'type' => 'text', 'text' => ['body' => $text]]]]]]]]]);

        return $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 's')], $body);
    }

    private function lastText(): string
    {
        $m = end($this->sent);

        return (string) ($m['text']['body'] ?? json_encode($m['template'] ?? []));
    }

    public function test_the_lecturer_sets_a_question_students_answer_in_the_app_and_the_answer_comes_at_reveal_time(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $this->join($asha);
        $page = $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->assertOk();
        $suggestion = $page->viewData('page')['props']['qotd']['suggestion'];
        $this->assertStringContainsString('Physics', $suggestion['stem']); // from the lecturer's own subject
        $bio = Question::query()->where('stem', 'Biology Q3')->sole();
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/qotd", ['question_id' => $bio->id, 'day' => '2026-12-14', 'send_at' => '11:00', 'reveal_at' => '19:00'])->assertForbidden();
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/qotd", ['question_id' => $suggestion['id'], 'day' => '2026-12-14', 'send_at' => '11:00', 'reveal_at' => '19:00'])->assertSessionHasNoErrors();
        $bq = BatchQuestion::query()->sole();

        Sanctum::actingAs($asha, ['study']);
        $this->assertSame([], $this->getJson('/api/v1/community/qotd')->json('questions')); // 10:00, before 11:00
        $this->travelTo(CarbonImmutable::parse('2026-12-14 11:05', 'Asia/Kolkata'));
        $q = $this->getJson('/api/v1/community/qotd')->assertOk()->json('questions.0');
        $this->assertFalse($q['revealed']);
        $this->assertArrayNotHasKey('is_correct', $q['question']['options'][0]);
        $a = $this->postJson("/api/v1/community/qotd/{$bq->id}", ['answer' => 'B'])->assertOk()->json('question');
        $this->assertTrue($a['answered']);
        $this->assertNull($a['correct']); // not told until the reveal
        $this->postJson("/api/v1/community/qotd/{$bq->id}", ['answer' => 'A'])->assertOk(); // first answer stands
        $this->assertSame(1, PracticeAttempt::query()->where('student_id', $asha->id)->count()); // counts in the skill score

        $this->travelTo(CarbonImmutable::parse('2026-12-14 19:01', 'Asia/Kolkata'));
        $r = $this->getJson('/api/v1/community/qotd')->json('questions.0');
        $this->assertTrue($r['revealed']);
        $this->assertFalse($r['correct']);
        $this->assertSame('A', $r['reveal']['key']);
        $this->assertSame('Sign slip', $r['reveal']['options'][1]['why']);
        $this->assertSame(['B' => 1], $r['reveal']['split']['choices']);

        $lect = $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->viewData('page')['props']['qotd']['recent'][0];
        $this->assertSame('B', $lect['tempting']);
        $this->assertSame(1, $lect['split']['answered']);
    }

    public function test_a_student_answers_the_question_of_the_day_by_replying_on_whatsapp(): void
    {
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->join($ravi);
        $ravi->profile->update(['whatsapp_ok' => true]);
        $q = Question::query()->where('stem', 'Physics Q2')->sole();
        app(QuestionOfTheDay::class)->set($this->lecturer, $this->batch, $q->load('topic'), '2026-12-14', '11:00', '19:00');
        $svc = app(QuestionOfTheDay::class);
        $this->assertSame(0, $svc->tick(CarbonImmutable::parse('2026-12-14 10:30', 'Asia/Kolkata'))['sent']);
        $this->assertSame(1, $svc->tick(CarbonImmutable::parse('2026-12-14 11:00', 'Asia/Kolkata'))['sent']);
        $this->assertStringContainsString('mva_question_of_the_day', $this->lastText());
        $this->assertStringContainsString('Reply A, B, C or D', json_encode($this->sent));

        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00', 'Asia/Kolkata'));
        $this->inbound('+919822222222', 'maybe');
        $this->assertStringContainsString('reply with the letter', $this->lastText());
        $this->inbound('+919822222222', ' a ');
        $this->assertStringContainsString('come at 19:00', $this->lastText());
        $this->assertSame(1, $svc->tick(CarbonImmutable::parse('2026-12-14 19:05', 'Asia/Kolkata'))['revealed']);
        $this->assertStringContainsString('You got it! The answer is A.', $this->lastText()); // free text inside the reply window
    }

    public function test_whatsapp_practice_sends_five_questions_one_at_a_time_and_stop_ends_it(): void
    {
        $ravi = $this->student('+919833333333', 'Kiran');
        Sanctum::actingAs($ravi, ['study']);
        $this->putJson('/api/v1/community/whatsapp', ['whatsapp_practice' => true, 'whatsapp_hour' => 18])->assertOk()->assertJsonPath('whatsapp_practice', false); // HQ has not switched it on
        AppSetting::put('whatsapp.daily_on', true);
        $this->putJson('/api/v1/community/whatsapp', ['whatsapp_practice' => true, 'whatsapp_hour' => 18])->assertOk()->assertJsonPath('whatsapp_practice', true);

        $svc = app(StudentWhatsapp::class);
        $this->assertSame(0, $svc->daily(CarbonImmutable::parse('2026-12-14 17:00', 'Asia/Kolkata')));
        $this->assertSame(1, $svc->daily(CarbonImmutable::parse('2026-12-14 18:05', 'Asia/Kolkata')));
        $this->assertSame(0, $svc->daily(CarbonImmutable::parse('2026-12-14 18:30', 'Asia/Kolkata'))); // once a day
        $this->assertStringContainsString('mva_daily_practice', $this->lastText());

        foreach (range(1, 5) as $i) {
            $this->inbound('+919833333333', 'A');
        }
        $this->assertStringContainsString('That is today’s 5 done', $this->lastText());
        $this->assertSame(5, PracticeAttempt::query()->where('student_id', $ravi->id)->count());
        $this->assertStringContainsString('Question 2 of 5', json_encode($this->sent, JSON_UNESCAPED_UNICODE));

        $this->inbound('+919833333333', 'STOP');
        $this->assertFalse($ravi->profile->fresh()->whatsapp_practice);
        $this->assertNull(WhatsappState::query()->where('student_id', $ravi->id)->value('pending_kind'));
    }
}
