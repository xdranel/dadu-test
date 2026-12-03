<?php

namespace App\Services;

use App\Models\Student;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class SidangTaStudentContext
{
    public function studentFor(User $user): Student
    {
        $numbers = array_values(array_filter([
            $user->username, $user->employee_id,
        ], fn($value) => filled($value)));
        $matches = Student::whereIn('student_number', $numbers)->limit(2)->get();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        if ($matches->isEmpty() && $user->email_verified_at !== null && filled($user->email)) {
            $email = mb_strtolower(trim($user->email));
            $query = Student::query();
            $column = $query->getConnection()->getDriverName() === 'mysql'
                ? 'CAST(LOWER(TRIM(email)) AS BINARY)' : 'LOWER(TRIM(email))';
            $matches = $query->whereRaw($column.' = ?', [$email])->limit(2)->get();
            if ($matches->count() === 1) {
                return $matches->first();
            }
        }

        throw ValidationException::withMessages([
            'student' => 'Akun belum terhubung dengan satu data mahasiswa yang valid',
        ]);
    }
}
