<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A morning or night tip from Gargi, built from the student's own plan, traps and mistakes. */
class Tip extends Model
{
    protected $fillable = ['student_id', 'day', 'slot', 'title', 'lines', 'data', 'pushed', 'read_at'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'lines' => 'array', 'data' => 'array', 'read_at' => 'datetime'];
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id, 'day' => $this->day->toDateString(), 'slot' => $this->slot, 'title' => $this->title,
            'lines' => $this->lines, 'data' => $this->data, 'read' => $this->read_at !== null, 'at' => $this->created_at?->toIso8601String(),
        ];
    }
}
