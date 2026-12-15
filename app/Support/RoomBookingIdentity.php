<?php

namespace App\Support;

use App\Models\Lecturer;
use App\Models\User;
use Illuminate\Support\Collection;

final class RoomBookingIdentity
{
    private const PLACEHOLDERS = ['', '-', '—', '–', '0', 'n/a', 'na', 'null', 'tidak ada'];

    private Collection $byEmail;

    private Collection $byNip;

    private Collection $byNidn;

    private Collection $byNuptk;

    private Collection $byCode;

    public function __construct()
    {
        $lecturers = Lecturer::get([
            'id',
            'name',
            'email_domain',
            'nip_ypt',
            'nidn',
            'nuptk',
            'lecturer_code',
            'study_program',
            'active_status',
            'is_external',
        ]);
        $this->byEmail = $lecturers->groupBy(fn (Lecturer $lecturer) => $this->key($lecturer->email_domain));
        $this->byNip = $lecturers->groupBy(fn (Lecturer $lecturer) => $this->key($lecturer->nip_ypt));
        $this->byNidn = $lecturers->groupBy(fn (Lecturer $lecturer) => $this->key($lecturer->nidn));
        $this->byNuptk = $lecturers->groupBy(fn (Lecturer $lecturer) => $this->key($lecturer->nuptk));
        $this->byCode = $lecturers->groupBy(fn (Lecturer $lecturer) => $this->key($lecturer->lecturer_code));
    }

    public function lecturerForUser(?User $user): ?Lecturer
    {
        if (! $user) {
            return null;
        }

        return $this->lecturer($user->email, $user->employee_id, $user->sso_staff_number, $user->name);
    }

    public function programOrUnit(?User $user): string
    {
        $lecturer = $this->lecturerForUser($user);
        $program = trim((string) $lecturer?->study_program);

        return $program !== '' && $program !== '-'
            ? $program
            : ($user?->unit?->name ?? '—');
    }

    public function lecturer(?string $email, ?string $employeeId, ?string $ssoStaffNumber = null, ?string $name = null): ?Lecturer
    {
        $byStaff = $this->resolveByStaffNumber($ssoStaffNumber, $name)
            ?? $this->resolveByEmployeeId($employeeId, $name);
        $byEmail = $this->resolveCandidates($this->byEmail, $email, $name);

        if ($byStaff && $byEmail && $byStaff->id !== $byEmail->id) {
            $nameKey = $this->nameKey($name);
            if ($nameKey !== '') {
                $staffMatchesName = $this->nameKey($byStaff->name) === $nameKey;
                $emailMatchesName = $this->nameKey($byEmail->name) === $nameKey;
                if ($emailMatchesName && ! $staffMatchesName) {
                    return $byEmail;
                }
            }

            return $byStaff;
        }

        return $byStaff ?? $byEmail;
    }

    public function programForCode(?string $code): ?string
    {
        return $this->resolveCandidates($this->byCode, $code)?->study_program;
    }

    private function resolveByStaffNumber(?string $staffNumber, ?string $name): ?Lecturer
    {
        return $this->resolveCandidates($this->byNip, $staffNumber, $name)
            ?? $this->resolveCandidates($this->byNidn, $staffNumber, $name)
            ?? $this->resolveCandidates($this->byNuptk, $staffNumber, $name);
    }

    private function resolveByEmployeeId(?string $employeeId, ?string $name): ?Lecturer
    {
        return $this->resolveByStaffNumber($employeeId, $name)
            ?? $this->resolveCandidates($this->byCode, $employeeId, $name);
    }

    private function resolveCandidates(Collection $index, ?string $value, ?string $name = null): ?Lecturer
    {
        $key = $this->key($value);
        if ($key === '') {
            return null;
        }

        $matches = $index->get($key);
        if (! $matches || $matches->isEmpty()) {
            return null;
        }

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $candidates = $matches;

        $internal = $candidates->filter(fn (Lecturer $lecturer) => ! $lecturer->is_external);
        if ($internal->isNotEmpty()) {
            $candidates = $internal;
        }

        $active = $candidates->filter(fn (Lecturer $lecturer) => mb_strtolower(trim((string) $lecturer->active_status)) === 'aktif');
        if ($active->isNotEmpty()) {
            $candidates = $active;
        }

        $withProgram = $candidates->filter(fn (Lecturer $lecturer) => $this->key($lecturer->study_program) !== '');
        if ($withProgram->isNotEmpty()) {
            $candidates = $withProgram;
        }

        if ($candidates->count() > 1 && $name !== null) {
            $nameKey = $this->nameKey($name);
            if ($nameKey !== '') {
                $sameName = $candidates->filter(fn (Lecturer $lecturer) => $this->nameKey($lecturer->name) === $nameKey);
                if ($sameName->isNotEmpty()) {
                    $candidates = $sameName;
                }
            }
        }

        return $candidates->count() === 1 ? $candidates->first() : null;
    }

    private function key(?string $value): string
    {
        $clean = str_replace("\xC2\xA0", ' ', (string) $value);
        $normalized = mb_strtolower(trim($clean));

        return in_array($normalized, self::PLACEHOLDERS, true) ? '' : $normalized;
    }

    private function nameKey(?string $value): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim(str_replace("\xC2\xA0", ' ', (string) $value)));

        return mb_strtolower((string) $clean);
    }
}
