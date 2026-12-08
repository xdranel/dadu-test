<?php

namespace App\Services;

use App\Models\Lecturer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class LecturerProgramAccess
{
    public function lecturerFor(User $user): ?Lecturer
    {
        $email = $this->identityKey($user->email);
        if ($user->email_verified_at === null && $user->isManualAccount()
            && app()->environment(['local', 'testing', 'staging'])) {
            return $this->simulationLecturer($email, $this->identityKey($user->employee_id));
        }

        $emailMatches = $this->matches('email_domain', $user->email_verified_at !== null ? $email : '');
        $nipMatches = $this->matches('nip_ypt', $user->isSsoAccount() ? $this->identityKey($user->sso_staff_number) : '');
        if ($emailMatches->count() > 1 || $nipMatches->count() > 1) {
            return null;
        }

        $byEmail = $emailMatches->first();
        $byNip = $nipMatches->first();
        if ($byEmail && $byNip && ! $byEmail->is($byNip)) {
            return null;
        }

        return $byEmail ?? $byNip;
    }

    private function simulationLecturer(string $email, string $employeeId): ?Lecturer
    {
        $matches = $this->matches('email_domain', $email);
        $lecturer = $matches->count() === 1 ? $matches->first() : null;

        // The test account is provisioned with its lecturer code as the employee ID.
        return $lecturer && $employeeId !== '' && $employeeId === $this->identityKey($lecturer->lecturer_code)
            ? $lecturer : null;
    }

    private function identityKey(?string $value): string
    {
        $key = mb_strtolower(trim((string) $value));

        return $key === '-' ? '' : $key;
    }

    private function matches(string $column, string $value): Collection
    {
        if ($value === '') {
            return collect();
        }

        $query = Lecturer::query();
        $expression = "LOWER(TRIM({$column}))";
        // MySQL's default collation can treat different accents as the same identity.
        if ($query->getConnection()->getDriverName() === 'mysql') {
            $expression = "CAST({$expression} AS BINARY)";
        }

        return $query->whereRaw($expression.' = ?', [$value])->limit(2)->get();
    }

    public function matchingPrograms(Builder $query, string $program): array
    {
        return (clone $query)->selectRaw($this->programColumn($query).' as study_program')
            ->whereNotNull('study_program')->distinct()->pluck('study_program')
            ->filter(fn ($value) => $this->sameProgram($program, $value))->values()->all();
    }

    public function programColumn(Builder $query): string
    {
        return $query->getConnection()->getDriverName() === 'mysql'
            ? 'CAST(study_program AS BINARY)' : 'study_program';
    }

    public function sameProgram(string $program, ?string $other): bool
    {
        $key = $this->programKey($program);

        return $key !== '' && $key === $this->programKey((string) $other);
    }

    private function programKey(string $program): string
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $program)));
        $key = preg_replace('/^s1\s+/u', '', $key);
        $key = preg_replace('/\s*-\s*kampus surabaya$/u', '', $key);

        return $key === 'digital bisnis' ? 'bisnis digital' : $key;
    }
}
