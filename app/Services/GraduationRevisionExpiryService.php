<?php

namespace App\Services;

use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDraft;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

class GraduationRevisionExpiryService
{
    public const NOTE = 'Ditolak otomatis karena revisi tidak dikirim sampai batas akhir verifikasi berkas pendaftaran yudisium.';

    public function run(): int
    {
        $count = 0;
        GraduationRegistration::where('requirements_version', 2)->where('status', 'needs_review')
            ->whereHas('period', fn ($period) => $period->revisionExpired())
            ->select(['id'])->chunkById(100, function ($registrations) use (&$count) {
                foreach ($registrations as $registration) {
                    if ($this->expire((int) $registration->id)) {
                        $count++;
                    }
                }
            });

        return $count;
    }

    public function expire(int $id): bool
    {
        $candidate = GraduationRegistration::select(['id', 'student_number'])->find($id);
        if (! $candidate) {
            return false;
        }

        return DB::transaction(function () use ($candidate) {
            // Match revision save/finalize/cleanup: student -> drafts -> source -> period.
            Student::where('student_number', $candidate->student_number)->lockForUpdate()->first();
            GraduationRegistrationDraft::where('source_registration_id', $candidate->id)
                ->where('status', 'active')->orderBy('id')->lockForUpdate()->get();
            $registration = GraduationRegistration::whereKey($candidate->id)->lockForUpdate()->first();
            if (! $registration || $registration->student_number !== $candidate->student_number
                || $registration->requirements_version !== 2 || $registration->status !== 'needs_review') {
                return false;
            }
            $period = GraduationPeriod::whereKey($registration->graduation_period_id)->lockForUpdate()->first();
            if (! $period || ! $period->revisionHasExpired()) {
                return false;
            }

            $registration->status = 'rejected';
            $registration->review_notes = self::NOTE;
            $registration->reviewed_by = null;
            $registration->reviewed_at = now();
            $registration->lock_version++;
            $registration->save();
            $registration->logAction('rejected', 'needs_review', 'rejected', self::NOTE, null);

            return true;
        }, 3);
    }
}
