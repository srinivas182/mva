<?php

namespace Tests\Unit;

use App\Services\Media\SceneValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 18A: board, slide, equation and graph scenes pass the same checks on the server as in the engine. */
class TeachingScenesTest extends TestCase
{
    use RefreshDatabase;

    private function doc(array $objects, array $events = []): array
    {
        return ['version' => 1, 'duration' => 20, 'background' => '#fff', 'camera' => 'front', 'objects' => $objects, 'events' => $events];
    }

    public function test_teaching_scenes_are_accepted(): void
    {
        $doc = $this->doc([
            ['id' => 'b', 'kind' => 'board', 'position' => [0, 1, 0], 'width' => 4, 'title' => 'Lens formula', 'steps' => [['t' => 1, 'text' => '\\frac{1}{v} - \\frac{1}{u} = \\frac{1}{f}', 'math' => true], ['t' => 5, 'text' => 'u = -30 cm']]],
            ['id' => 's', 'kind' => 'slide', 'position' => [0, 1, 0], 'width' => 4, 'title' => 'Remember', 'bullets' => [['t' => 2, 'text' => 'u is negative']]],
            ['id' => 'e', 'kind' => 'equation', 'position' => [0, 0, 0], 'tex' => 'P = \\frac{1}{f}', 'size' => 1],
            ['id' => 'g', 'kind' => 'graph', 'position' => [0, 0, 0], 'width' => 3, 'height' => 2, 'x' => [0, 5], 'y' => [0, 25], 'expr' => 'k*x^2', 'param' => ['name' => 'k', 'value' => 1]],
            ['id' => 'h', 'kind' => 'graph', 'position' => [0, 0, 0], 'width' => 3, 'height' => 2, 'x' => [-2, 2], 'y' => [-5, 5], 'expr' => '1/x'],
        ], [['t' => 10, 'action' => 'set', 'target' => 'g', 'value' => 3]]);
        $this->assertSame([], app(SceneValidator::class)->validate($doc));
    }

    public function test_broken_teaching_scenes_are_refused(): void
    {
        $v = app(SceneValidator::class);
        $this->assertNotEmpty($v->validate($this->doc([['id' => 'b', 'kind' => 'board', 'position' => [0, 0, 0], 'width' => 4, 'steps' => []]])));
        $this->assertNotEmpty($v->validate($this->doc([['id' => 'b', 'kind' => 'board', 'position' => [0, 0, 0], 'width' => 4, 'steps' => [['t' => 30, 'text' => 'late']]]])));
        $this->assertNotEmpty($v->validate($this->doc([['id' => 'g', 'kind' => 'graph', 'position' => [0, 0, 0], 'width' => 3, 'height' => 2, 'x' => [0, 5], 'y' => [0, 25], 'expr' => 'system(1)']])));
        $this->assertNotEmpty($v->validate($this->doc([['id' => 'g', 'kind' => 'graph', 'position' => [0, 0, 0], 'width' => 3, 'height' => 2, 'x' => [0, 5], 'y' => [0, 25], 'expr' => 'k*x']])));
        $this->assertNotEmpty($v->validate($this->doc([['id' => 'e', 'kind' => 'equation', 'position' => [0, 0, 0], 'tex' => 'x', 'size' => 1]], [['t' => 1, 'action' => 'set', 'target' => 'e', 'value' => 2]])));
    }
}
