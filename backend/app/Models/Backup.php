<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 15A: a database backup and whether it was checked by restoring it. */
class Backup extends Model
{
    protected $fillable = ['driver', 'disk', 'path', 'size', 'sha256', 'tables', 'status', 'note', 'verified_at', 'verify_ok', 'verify_note', 'encrypted', 'offsite_disk', 'offsite_path'];

    protected function casts(): array
    {
        return ['tables' => 'array', 'verified_at' => 'datetime', 'verify_ok' => 'boolean', 'encrypted' => 'boolean'];
    }
}
