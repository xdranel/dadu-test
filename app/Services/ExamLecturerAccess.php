<?php

namespace App\Services;

use App\Models\Lecturer;
use App\Models\User;

class ExamLecturerAccess
{
    public function __construct(private LecturerProgramAccess $lecturers) {}

    public function lecturerFor(User $user): ?Lecturer
    {
        if (! $user->hasRole('Pelaksana') || ! $user->can('exams_plot_lecturer')) {
            return null;
        }

        $lecturer = $this->lecturers->lecturerFor($user);
        $code = trim((string) $lecturer?->lecturer_code);

        return $code !== '' && $code !== '-' && $lecturer->active_status !== 'Tidak Aktif' ? $lecturer : null;
    }
}
