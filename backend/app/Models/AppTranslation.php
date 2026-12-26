<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 24D: one app word in one language ("tabs.today" → "ఈరోజు"), from AI or HQ. */
class AppTranslation extends Model
{
    protected $fillable = ['language', 'key', 'text', 'source'];
}
