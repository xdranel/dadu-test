<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KerjaPraktikStatusHistory extends Model
{
    protected $guarded = [];
    public function application() { return $this->belongsTo(KerjaPraktikApplication::class, 'application_id'); }
}
