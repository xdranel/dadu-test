<?php

namespace App\Services;

use App\Models\SidangTaRegistration;
use App\Models\User;
use App\Support\ReviewSemesterFilter;

/** Lecturer identity and program scope are resolved afresh for each request. */
class SidangTaProgramAccess
{
    public const PERMISSION = 'sidang_ta_registration_view_program';

    public const EXECUTION_PERMISSION = 'sidang_ta_registration_view_execution';

    public function __construct(private LecturerProgramAccess $lecturers) {}

    public function canViewProgram(User $user, string $permission = self::PERMISSION): bool
    {
        if (! $user->can($permission)) {
            return false;
        }

        $program = trim((string) $this->lecturers->lecturerFor($user)?->study_program);

        return $program !== '' && $program !== '-';
    }

    public function programFor(User $user, string $permission = self::PERMISSION): string
    {
        abort_unless($user->can($permission), 403);
        abort_if(trim((string) $user->email) === '', 403, 'Email akun belum terhubung dengan Data Dosen.');
        $lecturer = $this->lecturers->lecturerFor($user);
        abort_if($lecturer === null, 403,
            'Akses baca memerlukan satu Data Dosen dengan Email Domain yang sesuai akun. Hubungi administrator.');
        $program = trim((string) $lecturer->study_program);
        abort_if($program === '' || $program === '-', 403, 'Program studi pada Data Dosen belum tersedia.');

        return $program;
    }

    /** Use only complete program labels, never a substring or organizational unit. */
    public function matchingPrograms(string $program): array
    {
        return $this->lecturers->matchingPrograms(SidangTaRegistration::query(), $program);
    }

    public function authorize(User $user, SidangTaRegistration $registration, string $permission = self::PERMISSION): void
    {
        if ($user->can('sidang_ta_registration_review')) return;
        abort_unless($this->lecturers->sameProgram($this->programFor($user, $permission), $registration->study_program)
            && ReviewSemesterFilter::onlyCurrentSemester($registration->period()->getQuery())->exists(), 403);
    }
}
