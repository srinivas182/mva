<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A parent who gave consent, as the WhatsApp bot knows them. */
class ParentContact extends Model
{
    protected $fillable = ['student_id', 'phone', 'name', 'stopped_at', 'last_inbound_at', 'last_week', 'language'];

    protected function casts(): array
    {
        return ['stopped_at' => 'datetime', 'last_inbound_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ParentMessage::class);
    }
}
