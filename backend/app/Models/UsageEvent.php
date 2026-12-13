<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A counted quantity of something that costs money (see App\Services\Costs\Usage). */
class UsageEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['category', 'purpose', 'student_id', 'provider', 'unit', 'quantity', 'day', 'source'];

    protected function casts(): array
    {
        return ['quantity' => 'float'];
    }
}
