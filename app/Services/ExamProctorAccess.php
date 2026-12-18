<?php

namespace App\Services;

use App\Models\ExamProctorAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ExamProctorAccess
{
    public function __construct(
        private LecturerProgramAccess $lecturers,
        private SidangTaStudentContext $students,
    ) {}

    public function employees(): Builder
    {
        return User::query()->where('status', 'active')->where('auth_source', 'sso')
            ->whereNotNull('sso_staff_number')->whereNotIn('sso_staff_number', ['', '-'])
            ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'Pelaksana'))
            ->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', 'mahasiswa'))
            ->whereNotExists(fn ($query) => $query->select('lecturers.id')->from('lecturers')
                ->where(fn ($query) => $query
                    ->whereRaw('LOWER(TRIM(lecturers.nip_ypt)) = LOWER(TRIM(users.sso_staff_number))')
                    ->orWhere(fn ($query) => $query->whereNotNull('users.email_verified_at')
                        ->whereRaw('LOWER(TRIM(lecturers.email_domain)) = LOWER(TRIM(users.email))'))));
    }

    public function candidate(User $user): ?array
    {
        if ($user->status !== 'active') {
            return null;
        }

        if ($user->hasRole('mahasiswa')) {
            try {
                $student = $this->students->studentFor($user);

                return ['kind' => 'student', 'code' => $student->student_number];
            } catch (ValidationException) {
                return null;
            }
        }
        if (! $user->hasRole('Pelaksana')) {
            return null;
        }
        $lecturer = $this->lecturers->lecturerFor($user);
        if ($lecturer !== null) {
            return filled($lecturer->lecturer_code) && $lecturer->lecturer_code !== '-' && $lecturer->active_status !== 'Tidak Aktif'
                ? ['kind' => 'lecturer', 'code' => $lecturer->lecturer_code] : null;
        }

        return $this->employees()->whereKey($user->id)->exists()
            ? ['kind' => 'staff', 'code' => $user->sso_staff_number] : null;
    }

    public function ownAssignments(User $user): Builder
    {
        return ExamProctorAssignment::where('user_id', $user->id)
            ->whereHas('booking', fn (Builder $query) => $query->activeExamRooms())
            ->whereIn('kind', $user->hasRole('mahasiswa') ? ['student'] : ['lecturer', 'staff']);
    }
}
