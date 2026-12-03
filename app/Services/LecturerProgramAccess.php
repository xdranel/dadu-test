<?php

namespace App\Services;

use App\Models\Lecturer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LecturerProgramAccess
{
    public function lecturerFor(User $user): ?Lecturer
    {
        $email = mb_strtolower(trim((string) $user->email));
        if ($email === '' || $user->email_verified_at === null) {
            return null;
        }

        $query = Lecturer::query();
        // The database's default accent-insensitive collation must not widen identity matching.
        $column = $query->getConnection()->getDriverName() === 'mysql'
            ? 'CAST(LOWER(TRIM(email_domain)) AS BINARY)' : 'LOWER(TRIM(email_domain))';
        $matches = $query->whereRaw($column.' = ?', [$email])->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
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
