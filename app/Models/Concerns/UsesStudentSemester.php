<?php

namespace App\Models\Concerns;

use App\Models\AcademicPeriod;
use Illuminate\Database\Eloquent\Builder;

trait UsesStudentSemester
{
    public const INACTIVE_SEMESTER_MESSAGE = 'Periode ini tidak tertaut ke semester akademik aktif.';

    public function scopeInStudentSemester(Builder $query): Builder
    {
        return $query->where(fn (Builder $periods) => $periods
            ->whereHas('academicPeriod', fn (Builder $semester) => $semester->active())
            ->orWhere(fn (Builder $legacy) => $legacy->whereNull('academic_period_id')
                ->whereNotExists(AcademicPeriod::query()->select('id')->toBase())));
    }

    public function isInStudentSemester(): bool
    {
        return $this->newQuery()->whereKey($this->getKey())->inStudentSemester()->exists();
    }
}
