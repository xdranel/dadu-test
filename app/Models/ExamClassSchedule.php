<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExamClassSchedule extends Model
{
    protected $fillable = [
        'exam_period_id',
        'course_code',
        'course_class',
        'course_name',
        'proposed_starts_at',
        'proposed_ends_at',
        'preview_participants',
        'import_data',
    ];

    protected $casts = [
        'proposed_starts_at' => 'datetime',
        'proposed_ends_at' => 'datetime',
        'preview_participants' => 'integer',
        'import_data' => 'array',
    ];
}
