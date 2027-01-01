<?php

namespace Tests\Feature\Studio;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudioUpdate;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use App\Models\User;
use App\Services\Learning\TopicPack;
use App\Services\Studio\StudyMaterial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

/** Sprint 28D: mind maps, notes to print or read on a phone, the chapter booklet and cheat sheet, Kannada copies. */
class StudyMaterialTest extends TestCase
{
    use FakesAiMedia, RefreshDatabase;

    private Topic $topic;

    private Unit $unit;

    private User $admin;

    private ContentItem $notes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAiMedia();
        $this->admin = User::factory()->hqAdmin()->create();
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG', 'settings' => []]);
        $this->unit = Unit::create(['subject_id' => Subject::create(['exam_id' => $exam->id, 'name' => 'Chemistry', 'position' => 1])->id, 'label' => '1', 'title' => 'Some basic concepts', 'position' => 1]);
        $group = TopicGroup::create(['subject' => 'Chemistry', 'title' => 'Mole concept']);
        $this->topic = Topic::create(['unit_id' => $this->unit->id, 'topic_group_id' => $group->id, 'title' => 'Mole concept', 'position' => 1]);
        $make = fn (ContentType $t, array $body) => ContentItem::create(['topic_group_id' => $group->id, 'topic_id' => $this->topic->id, 'type' => $t, 'status' => ReviewStatus::Approved, 'body' => $body]);
        $this->notes = $make(ContentType::Notes, ['markdown' => "## The mole\n- 6.022 × 10²³ particles\n- The **Avogadro** number\n\n## Gases at STP\n- 22.4 L per mole"]);
        $make(ContentType::KeyFormulas, ['items' => ['n = m / M', 'N = n × Nᴀ']]);
        $make(ContentType::ExaminerCard, ['what_gets_asked' => ['Moles from mass'], 'common_traps' => ['Atoms vs molecules'], 'time_savers' => ['Always go through moles']]);
        $make(ContentType::Traps, ['items' => [['trap' => 'Atoms versus molecules', 'why_students_fall' => 'The question asks for atoms', 'how_to_avoid' => 'Multiply by atoms per molecule']]]);
        $make(ContentType::Tips, ['items' => ['Write units at every step']]);
        Question::create(['topic_id' => $this->topic->id, 'level' => 2, 'answer_type' => 'single', 'stem' => 'Moles in 36 g of water?', 'status' => ReviewStatus::Approved,
            'options' => [['label' => 'A', 'text' => '2', 'is_correct' => true], ['label' => 'B', 'text' => '1', 'is_correct' => false]], 'solution_steps' => ['M = 18 g/mol', 'n = 36 / 18 = 2']]);
    }

    public function test_the_mind_map_is_built_from_the_pack_and_versioned_when_remade(): void
    {
        $map = app(StudyMaterial::class)->build($this->topic);
        $this->assertSame('Mole concept', $map['center']);
        $this->assertSame(['ideas', 'formulas', 'asked', 'traps', 'tips'], array_column($map['branches'], 'key'));
        $this->assertSame(['The mole', 'Gases at STP'], array_column($map['branches'][0]['children'], 'label'));
        $this->assertSame(['6.022 × 10²³ particles', 'The Avogadro number'], $map['branches'][0]['children'][0]['points']);
        $this->assertSame('Multiply by atoms per molecule', $map['branches'][3]['children'][0]['note']);
        $this->assertSame(['Write units at every step', 'Always go through moles'], array_column($map['branches'][4]['children'], 'label'));

        $this->actingAs($this->admin)->post("/studio/topics/{$this->topic->id}/mind-map")->assertRedirect();
        $item = ContentItem::query()->where('type', ContentType::MindMap)->sole();
        $this->assertSame(ReviewStatus::InReview, $item->status);
        $this->get("/studio/topics/{$this->topic->id}?asset=mind_map")->assertInertia(fn ($p) => $p->where('summary.assets.mind_map.state', 'review')->where('detail.mind_map.body.center', 'Mole concept'));

        // Changing the notes marks the mind map "needs update"; remaking it saves version 2.
        $this->travel(1)->minutes();
        $this->notes->update(['body' => ['markdown' => "## The mole\n## Molar mass"]]);
        $this->assertTrue(StudioUpdate::query()->where('asset', 'mind_map')->exists());
        $this->travel(1)->minutes();
        $this->post("/studio/topics/{$this->topic->id}/mind-map")->assertRedirect();
        $this->assertSame(2, $item->fresh()->version);
        $this->assertSame(['The mole', 'Molar mass'], array_column($item->fresh()->body['branches'][0]['children'], 'label'));
    }

    public function test_students_get_the_mind_map_and_signed_links_to_notes_they_can_print(): void
    {
        app(StudyMaterial::class)->makeMindMap($this->admin, $this->topic);
        $student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi']);
        $pack = app(TopicPack::class)->forTopic($this->topic->load('unit.subject'), $student);
        $this->assertSame('Mole concept', $pack['mind_map']['center']);
        $this->assertSame(['kind' => 'lesson', 'chunk' => 'concept'], $pack['mind_map']['branches'][0]['link']);

        $this->get($pack['study_urls']['en'])->assertOk()->assertSee('Worked examples')->assertSee('Moles in 36 g of water?')->assertSee('n = 36 / 18 = 2')
            ->assertSee('Gases at STP')->assertSee('Print or save as PDF')->assertSee('+9198');
        $this->get($pack['study_urls']['kn'])->assertOk()->assertSee('ಮನೋನಕ್ಷೆ')->assertSee('English is shown for now');
        $this->get(str_replace('lang=en', 'lang=kn', $pack['study_urls']['en']))->assertForbidden(); // each language has its own signature

        $chapter = URL::temporarySignedRoute('units.booklet', now()->addDay(), ['unit' => $this->unit->id, 'student' => $student->id, 'lang' => 'en']);
        $this->get($chapter)->assertOk()->assertSee('Contents')->assertSee('Chapter mind map')->assertSee('Cheat sheet')->assertSee('n = m / M')->assertSee('Always go through moles');

        $this->get(route('topics.notes.pdf', ['topic' => $this->topic->id, 'student' => $student->id]))->assertForbidden(); // PDFs stay signed
    }

    public function test_the_kannada_copy_is_drafted_separately_and_checked_by_an_expert(): void
    {
        app(StudyMaterial::class)->makeMindMap($this->admin, $this->topic);
        StudioUpdate::query()->delete();
        $this->actingAs($this->admin)->post("/studio/topics/{$this->topic->id}/kannada")->assertSessionHasNoErrors();

        $notes = $this->notes->fresh();
        $this->assertSame(ReviewStatus::Approved, $notes->status, 'English stays approved');
        $this->assertStringStartsWith('[kn] ## The mole', $notes->body['kn']['markdown']);
        $this->assertFalse($notes->body['kn_checked']);
        $map = ContentItem::query()->where('type', ContentType::MindMap)->sole();
        $this->assertSame('[kn] Key ideas', $map->body['kn']['branches'][0]['label']);
        $this->assertSame('ideas', $map->body['kn']['branches'][0]['key'], 'bookkeeping keys are not translated');
        $this->assertSame(0, StudioUpdate::count(), 'adding a language does not mark anything for update');
        $this->get("/studio/topics/{$this->topic->id}")->assertInertia(fn ($p) => $p->where('kannada', 'unchecked'));

        $this->get("/studio/topics/{$this->topic->id}/print?lang=kn")->assertOk()->assertSee('[kn] Key ideas')->assertSee('not checked by an expert yet');
        $this->post("/studio/topics/{$this->topic->id}/kannada", ['checked' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->get("/studio/topics/{$this->topic->id}")->assertInertia(fn ($p) => $p->where('kannada', 'checked'));
        $this->get("/studio/topics/{$this->topic->id}/print?lang=kn")->assertDontSee('not checked by an expert yet');
    }

    public function test_the_cheat_sheet_lists_formulas_traps_time_savers_and_past_paper_weight(): void
    {
        $sheet = app(StudyMaterial::class)->cheatSheet($this->unit);
        $this->assertSame(['n = m / M', 'N = n × Nᴀ'], $sheet['rows'][0]['formulas']);
        $this->assertSame('Atoms versus molecules', $sheet['rows'][0]['traps'][0]['trap']);
        $this->assertSame(['Always go through moles'], $sheet['rows'][0]['savers']);
        $this->actingAs($this->admin)->get("/studio/chapters/{$this->unit->id}/cheat-sheet")->assertOk()->assertSee('Cheat sheet: Some basic concepts');
        $this->actingAs(User::factory()->expert(['Physics'])->create())->get("/studio/chapters/{$this->unit->id}/booklet")->assertForbidden();
        $this->post("/studio/topics/{$this->topic->id}/mind-map")->assertForbidden();
    }
}
