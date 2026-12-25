<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplyRun extends Model
{
    protected $fillable = ['cells', 'thin_cells', 'from_templates', 'ai_requested', 'estimate_inr', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array', 'estimate_inr' => 'float'];
    }
}
