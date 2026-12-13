<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the model shopping list: a model lessons need, with the CGTrader prompt.
 * Status: needed → prompt_ready → generated → uploaded → approved.
 */
class ModelRequest extends Model
{
    protected $fillable = [
        'name', 'key', 'subject', 'prompt', 'parts', 'high_risk', 'used_in', 'status', 'model_asset_id', 'generated_at',
    ];

    protected function casts(): array
    {
        return ['parts' => 'array', 'used_in' => 'array', 'high_risk' => 'boolean', 'generated_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(ModelAsset::class, 'model_asset_id');
    }

    /** "Convex Lens", "convex lens " and "a convex lens" become the same shopping-list line. */
    public static function keyFor(string $name): string
    {
        $text = trim(mb_strtolower(preg_replace('/[^\p{L}\p{N}\s-]+/u', ' ', $name) ?? ''));
        $words = array_values(array_filter(preg_split('/\s+/', $text) ?: [], fn ($w) => ! in_array($w, ['a', 'an', 'the'], true)));

        return implode(' ', $words);
    }
}
