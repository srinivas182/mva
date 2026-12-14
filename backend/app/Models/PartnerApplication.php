<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sprint 9B: a school, coaching centre, teacher or NGO asking to become a partner (website form). */
class PartnerApplication extends Model
{
    protected $fillable = ['organisation', 'kind', 'contact_name', 'phone', 'email', 'state', 'city', 'students', 'message', 'status',
        'partner_id', 'reviewed_by', 'reviewed_at', 'decline_note', 'ip'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }
}
