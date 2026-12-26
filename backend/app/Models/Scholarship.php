<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 22D: a scholarship students may qualify for, with simple rules HQ keeps up to date. */
class Scholarship extends Model
{
    protected $fillable = ['name', 'provider', 'link', 'who', 'amount', 'documents', 'rules', 'deadline', 'verified', 'active'];

    protected function casts(): array
    {
        return ['rules' => 'array', 'deadline' => 'date', 'verified' => 'boolean', 'active' => 'boolean'];
    }
}
