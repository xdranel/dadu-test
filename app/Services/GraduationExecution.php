<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\GraduationExecutionSetting;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDraft;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GraduationExecution
{
    public const RESULTS = ['pending' => 'Pending', 'passed' => 'Lulus', 'failed' => 'Gagal'];

    public const PENDING = ['carry_over' => 'Dianulir ke Semester Depan', 'documents' => 'Menunggu Berkas'];

    public static function canManage(User $user): bool
    {
        return $user->hasAnyRole(['Akademik', 'admin']) && $user->can('graduation_registration_review');
    }

    public static function firstPeriod(?int $academicId): ?GraduationPeriod
    {
        return $academicId ? GraduationPeriod::where('academic_period_id', $academicId)->orderBy('open_at')->orderBy('id')->first() : null;
    }

    public function effectivePeriod(GraduationRegistration $registration): ?GraduationPeriod
    {
        return $registration->executionPeriod ?? ($registration->outcome_academic_period_id
            ? self::firstPeriod($registration->outcome_academic_period_id) : $registration->period);
    }

    public function carryForward(AcademicPeriod $semester, User $actor): void
    {
        $earlier = $this->earlierTerms($semester);
        $periodId = self::firstPeriod($semester->id)?->id;
        GraduationRegistration::where('execution_result', 'pending')->where('execution_pending_reason', 'carry_over')
            ->where(fn ($query) => $query->whereIn('outcome_academic_period_id', clone $earlier)
                ->orWhere(fn ($original) => $original->whereNull('outcome_academic_period_id')
                    ->whereHas('period', fn ($period) => $period->whereIn('academic_period_id', clone $earlier))))
            ->lockForUpdate()->get()->each(function (GraduationRegistration $registration) use ($semester, $periodId, $actor) {
                $registration->forceFill(['outcome_academic_period_id' => $semester->id, 'execution_period_id' => $periodId,
                    'execution_version' => $registration->execution_version + 1])->save();
                $this->log($registration, $actor, 'execution_carried', 'pending', ['academic_period_id' => $semester->id, 'period_id' => $periodId]);
            });
    }

    public function waitingDocumentsFromEarlierTerms(AcademicPeriod $semester): int
    {
        return GraduationRegistration::where('execution_result', 'pending')->where('execution_pending_reason', 'documents')
            ->whereHas('executionPeriod', fn ($period) => $period->whereIn('academic_period_id', $this->earlierTerms($semester)))
            ->count();
    }

    private function earlierTerms(AcademicPeriod $semester)
    {
        return AcademicPeriod::where(fn ($query) => $query->where('year', '<', $semester->year)
            ->orWhere(fn ($sameYear) => $sameYear->where('year', $semester->year)->where('semester', '<', $semester->semester)))->select('id');
    }

    public function write(User $actor, array $ids, array $versions, string $operation, array $input = []): void
    {
        abort_unless(self::canManage($actor), 403);
        DB::transaction(function () use ($actor, $ids, $versions, $operation, $input) {
            $semester = AcademicPeriod::orderBy('id')->lockForUpdate()->get()->firstWhere('is_active', true);
            $numbers = GraduationRegistration::whereIn('id', $ids)->pluck('student_number');
            Student::whereIn('student_number', $numbers)->orderBy('id')->lockForUpdate()->get();
            $registrations = GraduationRegistration::executionParticipants()->whereIn('id', $ids)
                ->orderBy('id')->lockForUpdate()->get();
            abort_unless($registrations->count() === count($ids), 404);
            foreach ($registrations as $registration) {
                abort_unless($registration->execution_version === (int) $versions[$registration->id], 409, 'Pengajuan berubah. Muat ulang sebelum mencoba kembali.');
                $period = $this->effectivePeriod($registration);
                if (! $semester || ! $period || $period->academic_period_id !== $semester->id
                    || ! GraduationExecutionSetting::open()->where('graduation_period_id', $period->id)->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['execution' => 'Aktifkan jadwal pelaksanaan periode yang sesuai sebelum mengubah peserta.']);
                }
                $before = $registration->execution_result;
                $changes = match ($operation) {
                    'outcome' => $this->outcomeChanges($registration, $input),
                    'undo' => $this->undoChanges($registration),
                    'note' => ['execution_notes' => $input['notes'] ?? null],
                };
                $registration->forceFill($changes + ['execution_period_id' => $period->id,
                    'execution_version' => $registration->execution_version + 1])->save();
                $action = match ($operation) {
                    'outcome' => 'execution_outcome_set', 'undo' => 'execution_outcome_undone', 'note' => 'execution_note_updated',
                };
                $this->log($registration, $actor, $action, $before, $changes);
            }
        }, 3);
    }

    private function outcomeChanges(GraduationRegistration $registration, array $input): array
    {
        abort_unless($registration->execution_result === 'pending', 409, 'Batalkan hasil sebelumnya sebelum menetapkan hasil baru.');
        if ($input['result'] === 'passed') {
            abort_unless($registration->status === GraduationRegistration::STATUS_APPROVED, 422,
                'Selesaikan revisi dan setujui kembali pendaftaran melalui Review Yudisium sebelum menetapkan Lulus.');
            if ($registration->execution_pending_reason === 'documents') {
                $pendingEvent = $registration->logs()->where('action', 'execution_outcome_set')
                    ->where('metadata->execution_pending_reason', 'documents')->reorder('id', 'desc')->value('id');
                abort_unless($pendingEvent && $registration->logs()->where('action', 'resubmitted')->where('id', '>', $pendingEvent)->exists(),
                    422, 'Mahasiswa harus mengirim revisi berkas sebelum hasil Lulus dapat ditetapkan.');
            }
            if ($registration->requirements_version === 2) {
                if ($blockers = app(GraduationReviewService::class)->approvalBlockers($registration->load('documents'))) {
                    throw ValidationException::withMessages($blockers);
                }
            }
        }

        return ['execution_result' => $input['result'],
            'execution_pending_reason' => $input['result'] === 'pending' ? $input['pending_reason'] : null];
    }

    private function undoChanges(GraduationRegistration $registration): array
    {
        abort_if($registration->execution_result === 'pending' && ! $registration->execution_pending_reason, 422, 'Belum ada hasil yang dapat dibatalkan.');
        if ($registration->execution_result === 'failed') {
            $number = $registration->student_number;
            abort_if(GraduationRegistrationDraft::where('student_number', $number)->where('status', 'active')
                ->where(fn ($draft) => $draft->whereNull('source_registration_id')->orWhere('source_registration_id', '!=', $registration->id))->exists()
                || GraduationRegistration::forStudent($number)->where('id', '>', $registration->id)->exists(), 409,
                'Mahasiswa sudah memiliki draft atau pengajuan baru setelah hasil Gagal.');
        }

        return ['execution_result' => 'pending', 'execution_pending_reason' => null];
    }

    private function log(GraduationRegistration $registration, User $actor, string $action, string $before, array $metadata): void
    {
        $registration->logs()->create(['action' => $action, 'from_status' => $before, 'to_status' => $registration->execution_result,
            'notes' => $metadata['execution_notes'] ?? null, 'performed_by' => $actor->id, 'performed_at' => now(), 'metadata' => $metadata]);
    }
}
