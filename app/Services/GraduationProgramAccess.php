<?php

namespace App\Services;

use App\Models\GraduationRegistration;
use App\Models\User;
use App\Support\ReviewSemesterFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class GraduationProgramAccess
{
    public const PERMISSION = 'graduation_registration_view_program';

    public const EXECUTION_PERMISSION = 'graduation_registration_view_execution';

    public function __construct(private LecturerProgramAccess $lecturers) {}

    public function canViewProgram(User $user): bool
    {
        return $this->programFor($user) !== null;
    }

    public function programFor(User $user, string $permission = self::PERMISSION): ?string
    {
        if (! $user->hasRole('Pelaksana') || ! $user->can($permission)) {
            return null;
        }

        $program = trim((string) $this->lecturers->lecturerFor($user)?->study_program);

        return $program === '' || $program === '-' ? null : $program;
    }

    public function scope(Builder $query, string $program): Builder
    {
        return $this->forProgram($query->whereHas('period', ReviewSemesterFilter::onlyCurrentSemester(...))
            ->whereIn('status', array_keys(GraduationReviewQuery::STATUSES)), $program);
    }

    public function forProgram(Builder $query, string $program): Builder
    {
        $programs = $this->lecturers->matchingPrograms(GraduationRegistration::query(), $program);

        return $query->whereIn(DB::raw($this->lecturers->programColumn($query)), $programs);
    }

    public function authorize(User $user, GraduationRegistration $registration): void
    {
        if ($user->can(['graduation_registration_review', 'edit-graduation-payment'])) {
            return;
        }

        $program = $this->programFor($user);
        abort_unless($program !== null && isset(GraduationReviewQuery::STATUSES[$registration->status])
            && $this->lecturers->sameProgram($program, $registration->study_program)
            && ReviewSemesterFilter::onlyCurrentSemester($registration->period()->getQuery())->exists(), 403);
    }
}
