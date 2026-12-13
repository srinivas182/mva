<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParentMessage extends Model
{
    protected $fillable = ['parent_contact_id', 'direction', 'kind', 'data', 'status'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ParentContact::class, 'parent_contact_id');
    }
}
