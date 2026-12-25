<?php

namespace App\Services\Media;

use App\Models\ModelAsset;
use App\Support\SafeMath;

/**
 * Server-side checks for scene files (mirrors packages/scene-engine/src/validate.ts).
 * Returns plain-language problems; an empty list means the scene can be saved.
 */
class SceneValidator
{
    private const KINDS = ['model', 'label', 'arrow', 'text', 'rays', 'board', 'slide', 'equation', 'graph'];

    private const ACTIONS = ['show', 'hide', 'move', 'rotate', 'highlight', 'explode', 'camera', 'set'];

    private const PRESETS = ['front', 'side', 'top', 'three_quarter', 'close_up', 'orbit'];

    private const OPTICS = ['convex_lens', 'concave_lens', 'concave_mirror', 'convex_mirror'];

    /** @return list<string> */
    public function validate(mixed $doc): array
    {
        if (! is_array($doc)) {
            return ['Scene is empty.'];
        }
        $errors = [];
        if (($doc['version'] ?? null) !== 1) {
            $errors[] = 'Unknown scene version.';
        }
        $duration = $doc['duration'] ?? 0;
        if (! is_numeric($duration) || $duration <= 0 || $duration > 600) {
            $errors[] = 'Duration must be between 0 and 600 seconds.';
        }
        if (! in_array($doc['camera'] ?? null, self::PRESETS, true)) {
            $errors[] = 'Unknown camera preset.';
        }
        $objects = $doc['objects'] ?? null;
        if (! is_array($objects) || count($objects) > 40) {
            return [...$errors, 'A scene needs a list of at most 40 objects.'];
        }
        $ids = [];
        foreach ($objects as $o) {
            $id = $o['id'] ?? null;
            if (! is_string($id) || $id === '' || isset($ids[$id])) {
                $errors[] = 'Every object needs its own id.';
            }
            $ids[(string) $id] = true;
            $kind = $o['kind'] ?? null;
            if (! in_array($kind, self::KINDS, true)) {
                $errors[] = "Object \"{$id}\" has an unknown kind.";

                continue;
            }
            $ok = match ($kind) {
                'model' => is_int($o['modelId'] ?? null) && $this->vec3($o['position'] ?? null) && $this->vec3($o['rotation'] ?? null) && is_numeric($o['scale'] ?? null) && $o['scale'] > 0,
                'label', 'text' => is_string($o['text'] ?? null) && trim($o['text']) !== '' && mb_strlen($o['text']) <= 200 && $this->vec3($o['position'] ?? null),
                'arrow' => $this->vec3($o['from'] ?? null) && $this->vec3($o['to'] ?? null),
                'rays' => in_array($o['optic'] ?? null, self::OPTICS, true) && ($o['focalLength'] ?? 0) > 0 && ($o['objectDistance'] ?? 0) > 0 && ($o['objectHeight'] ?? 0) > 0 && $this->vec3($o['position'] ?? null),
                // Sprint 18A: teaching scenes.
                'board' => $this->vec3($o['position'] ?? null) && ($o['width'] ?? 0) > 0 && $this->timed($o['steps'] ?? null, (float) $duration),
                'slide' => $this->vec3($o['position'] ?? null) && ($o['width'] ?? 0) > 0 && is_string($o['title'] ?? null) && trim($o['title']) !== '' && $this->timed($o['bullets'] ?? null, (float) $duration),
                'equation' => $this->vec3($o['position'] ?? null) && is_string($o['tex'] ?? null) && trim($o['tex']) !== '' && mb_strlen($o['tex']) <= 300 && ($o['size'] ?? 0) > 0,
                'graph' => $this->graph($o),
            };
            if (! $ok) {
                $errors[] = "Object \"{$id}\" is missing required settings.";
            }
        }
        foreach ($doc['events'] ?? [] as $e) {
            $action = $e['action'] ?? null;
            $t = $e['t'] ?? -1;
            if (! in_array($action, self::ACTIONS, true)) {
                $errors[] = 'An event has an unknown action.';

                continue;
            }
            if (! is_numeric($t) || $t < 0 || $t > $duration) {
                $errors[] = "Event \"{$action}\" at {$t}s is outside the scene.";
            }
            $points = $action === 'camera' ? in_array($e['preset'] ?? null, self::PRESETS, true) : isset($ids[$e['target'] ?? '']);
            if (! $points) {
                $errors[] = "Event \"{$action}\" at {$t}s points at nothing.";
            }
            if (in_array($action, ['move', 'rotate'], true) && ! $this->vec3($e['to'] ?? null)) {
                $errors[] = "Event \"{$action}\" at {$t}s needs a target value.";
            }
            if ($action === 'set') {
                $g = collect($objects)->firstWhere('id', $e['target'] ?? null);
                if (($g['kind'] ?? null) !== 'graph' || empty($g['param']) || ! is_numeric($e['value'] ?? null)) {
                    $errors[] = "Event \"set\" at {$t}s needs a graph with a parameter and a value.";
                }
            }
        }
        $modelIds = collect($objects)->where('kind', 'model')->pluck('modelId')->unique();
        $known = ModelAsset::query()->whereIn('id', $modelIds)->whereIn('status', ['checked', 'approved'])->pluck('id');
        if ($modelIds->diff($known)->isNotEmpty()) {
            $errors[] = 'The scene uses a model that is not in the library or not checked yet.';
        }

        return array_values(array_unique($errors));
    }

    /** Steps or bullets: text, and a time inside the scene. */
    private function timed(mixed $items, float $duration): bool
    {
        return is_array($items) && $items !== [] && count($items) <= 20 && collect($items)->every(fn ($x) => is_array($x)
            && is_string($x['text'] ?? null) && trim($x['text']) !== '' && mb_strlen($x['text']) <= 200
            && is_numeric($x['t'] ?? null) && $x['t'] >= 0 && $x['t'] <= $duration);
    }

    /** A graph: size, ranges, and a formula MVA's safe calculator can work out (in x and the parameter). */
    private function graph(array $o): bool
    {
        $x = $o['x'] ?? null;
        $y = $o['y'] ?? null;
        if (! ($this->vec3($o['position'] ?? null) && ($o['width'] ?? 0) > 0 && ($o['height'] ?? 0) > 0
            && is_array($x) && count($x) === 2 && $x[1] > $x[0] && is_array($y) && count($y) === 2 && $y[1] > $y[0]
            && is_string($o['expr'] ?? null) && trim($o['expr']) !== '' && mb_strlen($o['expr']) <= 200)) {
            return false;
        }
        $vars = ['x' => ($x[0] + $x[1]) / 2 ?: 1];
        if (! empty($o['param'])) {
            $vars[(string) ($o['param']['name'] ?? 'k')] = (float) ($o['param']['value'] ?? 1);
        }
        try {
            foreach (SafeMath::names($o['expr']) as $name) {
                if (! array_key_exists($name, $vars)) {
                    return false;
                }
            }
            SafeMath::evaluate($o['expr'], $vars);
        } catch (\InvalidArgumentException $e) {
            // A point outside the domain (1/x at x = 0) is fine; a broken formula is not.
            return str_contains($e->getMessage(), 'Division by zero') || str_contains($e->getMessage(), 'not a number');
        }

        return true;
    }

    private function vec3(mixed $v): bool
    {
        return is_array($v) && count($v) === 3 && array_is_list($v) && collect($v)->every(fn ($n) => is_int($n) || is_float($n));
    }
}
