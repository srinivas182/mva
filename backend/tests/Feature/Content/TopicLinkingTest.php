<?php

namespace Tests\Feature\Content;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCurriculum;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class TopicLinkingTest extends TestCase
{
    use BuildsCurriculum, FakesAiMedia, RefreshDatabase;

    public function test_same_topic_in_another_exam_shares_a_group_and_others_do_not(): void
    {
        $neet = $this->examWithCurriculum('neet-ug', 'NEET UG');
        $jee = $this->examWithCurriculum('jee-main', 'JEE Main', ['subjects' => [
            ['name' => 'Physics', 'units' => [['title' => 'Optics', 'text' => '', 'topics' => [
                ['title' => 'Thin lens formula and lens maker formula'],
                ['title' => 'Young double slit experiment fringe width'],
            ]]]],
        ]]);

        $neetLens = $this->topicTitled($neet, 'Thin lens');
        $jeeLens = $this->topicTitled($jee, 'Thin lens');
        $jeeYdse = $this->topicTitled($jee, 'Young');
        $this->assertSame($neetLens->topic_group_id, $jeeLens->topic_group_id);
        $this->assertNotSame($neetLens->topic_group_id, $jeeYdse->topic_group_id);
    }

    public function test_hq_links_and_unlinks_by_hand(): void
    {
        $this->fakeAiMedia();
        $neet = $this->examWithCurriculum('neet-ug', 'NEET UG');
        $jee = $this->examWithCurriculum('jee-main', 'JEE Main', ['subjects' => [
            ['name' => 'Physics', 'units' => [['title' => 'Ray optics', 'text' => '', 'topics' => [['title' => 'Mirrors']]]]],
        ]]);
        $mirrors = $this->topicTitled($jee, 'Mirrors');
        $reflection = $this->topicTitled($neet, 'Reflection');
        $admin = User::factory()->hqAdmin()->create();

        $this->actingAs($admin)->post("/hq/topics/{$mirrors->id}/link", ['target_id' => $reflection->id])->assertRedirect();
        $this->assertSame($reflection->topic_group_id, $mirrors->fresh()->topic_group_id);

        $this->get("/hq/topics/{$mirrors->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->component('hq/topics/show')->has('linked', 1));

        $this->post("/hq/topics/{$mirrors->id}/unlink")->assertRedirect();
        $this->assertNotSame($reflection->topic_group_id, $mirrors->fresh()->topic_group_id);

        $other = $this->topicTitled($neet, 'Thin lens');
        $this->post("/hq/topics/{$other->id}/link", ['target_id' => $reflection->id])->assertStatus(422);
    }
}
