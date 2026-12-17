<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamPeriod extends Model
{
    public const LABELS = [
        'uts' => 'Ulangan Tengah Semester',
        'uas' => 'Ulangan Akhir Semester',
    ];

    protected $fillable = [
        'academic_period_id',
        'type',
        'plotting_starts_at',
        'plotting_ends_at',
        'exam_starts_at',
        'exam_ends_at',
    ];

    protected $casts = [
        'plotting_starts_at' => 'datetime',
        'plotting_ends_at' => 'datetime',
        'exam_starts_at' => 'datetime',
        'exam_ends_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function scopeVisibleToStudents(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')
            ->whereHas('academicPeriod', fn (Builder $semester) => $semester->active());
    }
}
