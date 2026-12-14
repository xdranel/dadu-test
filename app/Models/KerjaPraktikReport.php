<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KerjaPraktikReport extends Model
{
    protected $guarded = [];
    protected $casts = ['documents' => 'array', 'actual_start' => 'date', 'actual_end' => 'date', 'presentation_date' => 'date'];
    public function application() { return $this->belongsTo(KerjaPraktikApplication::class, 'application_id'); }
}
