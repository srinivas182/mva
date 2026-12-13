<?php

namespace App\Models;

use App\Models\Concerns\Reviewable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The 3D scene for one scene of a lesson script. Status: draft (HQ is building it) →
 * in_review (sent to a subject expert) → approved or changes_requested.
 */
class LessonScene extends Model
{
    use Reviewable;

    public const STATUSES = ['draft', 'in_review', 'changes_requested', 'approved'];

    protected $attributes = ['version' => 1, 'status' => 'draft'];

    protected $fillable = ['content_item_id', 'scene_index', 'doc', 'duration', 'status', 'version', 'drafted_by', 'updated_by', 'paused'];

    protected function casts(): array
    {
        return ['doc' => 'array', 'duration' => 'float', 'paused' => 'boolean'];
    }

    public function snapshotFields(): array
    {
        return ['doc', 'duration', 'status'];
    }

    public function script(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class, 'content_item_id');
    }

    /** @return list<int> library model ids the scene uses */
    public function modelIds(): array
    {
        return collect($this->doc['objects'] ?? [])->where('kind', 'model')->pluck('modelId')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
