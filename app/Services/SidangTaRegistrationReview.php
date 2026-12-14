<?php

namespace App\Services;

use App\Models\SidangTaRegistration;
use App\Models\SidangTaRegistrationDocument;
use App\Models\SidangTaRegistrationDraft;
use App\Models\SidangTaRegistrationDraftDocument;
use App\Models\Student;
use App\Models\User;
use App\Support\SidangTaReviewEligibility as Eligibility;
use App\Support\SidangTaMeetRequirements;
use App\Support\SidangTaRevisionContract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class SidangTaRegistrationReview
{
    public function canReviewStatus(SidangTaRegistration $registration): bool
    {
        return $registration->status === 'submitted'
            || ($registration->status === 'needs_review' && ! $registration->period?->revisionIsOpen());
    }

    private function locked(SidangTaRegistration $registration, int $version, array $allowedStatuses = ['submitted']): SidangTaRegistration
    {
        $locked = SidangTaRegistration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
        abort_unless($locked->lock_version === $version, 409, 'Pengajuan berubah. Muat ulang sebelum meninjau.');
        abort_unless($locked->requirements_version === 2, 409,
            'Persyaratan pengajuan tidak sesuai. Muat ulang atau hubungi petugas.');
        abort_unless((in_array($locked->status, $allowedStatuses, true) || $this->canReviewStatus($locked)), 422,
            'Peninjauan terkunci. Pengajuan sedang direvisi atau sudah diputuskan.');

        return $locked;
    }

    public function document(User $user, SidangTaRegistration $registration, SidangTaRegistrationDocument $document,
        int $version, string $status, ?string $notes): SidangTaRegistration
    {
        abort_unless($user->can('review-sidang-ta'), 403);
        $deferred = $status === SidangTaRegistrationDocument::PAYMENT_DEFERRED;
        abort_unless($deferred || in_array($status, ['verified', 'rejected'], true), 422);
        $notes = trim($notes ?? '');
        $notes = $notes === '' ? null : $notes;
        if ($status === 'rejected' && $notes === null) {
            throw ValidationException::withMessages(['notes' => 'Isi catatan perbaikan dokumen.']);
        }

        return DB::transaction(function () use ($user, $registration, $document, $version, $status, $notes, $deferred) {
            $locked = $this->locked($registration, $version);
            $doc = $locked->documents()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($doc->document_type, Eligibility::requiredTypes($locked), true), 422,
                'Dokumen ini tidak berlaku untuk cabang biodata pengajuan.');
            abort_if($deferred && $doc->document_type !== SidangTaMeetRequirements::PAYMENT_PROOF, 422,
                'Pending hanya tersedia untuk dokumen pembayaran wisuda.');
            if ($status === 'verified' && ! Eligibility::canVerifyDocument($locked, $doc)) {
                throw ValidationException::withMessages([
                    'document' => 'Tandai surat penundaan sebagai Pending dan konfirmasi pembayaran melalui Data Akademik.',
                ]);
            }
            if ($status !== 'rejected' && ! Storage::disk('local')->exists($doc->file_path)) {
                throw ValidationException::withMessages(['document' => 'Berkas tidak ditemukan. Minta mahasiswa mengunggah ulang.']);
            }
            if ($status === 'verified') {
                $notes = null;
            }
            if ($doc->reviewStatus() === $status && $doc->notes === $notes) {
                return $locked;
            }
            $labels = SidangTaRegistrationDocument::REVIEW_LABELS;
            $oldDocumentStatus = $labels[$doc->reviewStatus()] ?? $doc->status;
            $doc->payment_deferred_at = $deferred ? ($doc->payment_deferred_at ?? now()) : null;
            $doc->status = $deferred ? 'pending' : $status;
            $doc->notes = $notes;
            $doc->save();
            $locked->reviewed_by = $user->id;
            $locked->reviewed_at = now();
            $locked->lock_version++;
            $locked->save();
            $logNotes = SidangTaRegistration::DOCUMENT_TYPES[$doc->document_type].': '.$oldDocumentStatus.' → '.$labels[$status];
            if ($notes !== null) {
                $logNotes .= '. Catatan: '.$notes;
            }
            $locked->logAction(match ($status) {
                'verified' => 'document_verified',
                'rejected' => 'document_rejected',
                default => 'document_payment_deferred',
            },
                $locked->status, $locked->status, $logNotes, $user->id);

            return $locked;
        }, 3);
    }

    public function approvalCancellationBlocker(SidangTaRegistration $registration): ?string
    {
        return app(SidangTaBookingLifecycle::class)->approvalWithdrawalBlocker($registration);
    }

    public function cancelApproval(User $user, SidangTaRegistration $registration, int $version): SidangTaRegistration
    {
        abort_unless($user->can('review-sidang-ta'), 403);

        return DB::transaction(function () use ($user, $registration, $version) {
            // Same student-first order as draft finalization. Historical data may lack its Student row.
            Student::where('student_number', $registration->student_number)->lockForUpdate()->first();
            // Serialize reopening historical approvals for this NIM, including when Student is absent.
            $sameStudent = SidangTaRegistration::where('student_number', $registration->student_number)
                ->orderBy('id')->lockForUpdate()->get();
            $locked = $sameStudent->firstWhere('id', $registration->id);
            abort_unless($locked && $locked->lock_version === $version, 409,
                'Pengajuan berubah. Muat ulang sebelum meninjau.');
            abort_unless($locked->requirements_version === 2, 409,
                'Persyaratan pengajuan tidak sesuai. Muat ulang atau hubungi petugas.');
            abort_unless($locked->status === 'approved', 422, 'Hanya pengajuan disetujui yang dapat dibatalkan persetujuannya.');
            $locked->setRelation('period', $locked->period()->lockForUpdate()->firstOrFail());
            if ($message = $this->approvalCancellationBlocker($locked)) {
                throw ValidationException::withMessages(['action' => $message]);
            }
            abort_if($sameStudent->contains(fn ($other) => $other->id !== $locked->id
                && in_array($other->status, ['submitted', 'needs_review'], true)), 409,
                'Persetujuan tidak dapat dibatalkan karena mahasiswa sudah memiliki pengajuan aktif lain.');
            app(SidangTaBookingLifecycle::class)->cancelOnApprovalWithdrawal($locked, $user);
            $locked->status = 'submitted';
            $locked->reviewed_by = null;
            $locked->reviewed_at = null;
            $locked->lock_version++;
            $locked->save();
            $locked->logAction('approval_cancelled', 'approved', 'submitted',
                'Persetujuan dibatalkan untuk peninjauan ulang. Status verifikasi berkas tetap dipertahankan.', $user->id);

            return $locked;
        }, 3);
    }

    public function reopenRejected(User $user, SidangTaRegistration $registration, int $version): SidangTaRegistration
    {
        return $this->returnToReview($user, $registration, $version, 'rejected');
    }

    private function returnToReview(User $user, SidangTaRegistration $registration, int $version, string $expected): SidangTaRegistration
    {
        abort_unless($user->can('review-sidang-ta'), 403);

        return DB::transaction(function () use ($user, $registration, $version, $expected) {
            Student::where('student_number', $registration->student_number)->lockForUpdate()->first();
            $drafts = SidangTaRegistrationDraft::where('source_registration_id', $registration->id)
                ->where('status', SidangTaRegistrationDraft::STATUS_ACTIVE)->orderBy('id')->lockForUpdate()->get();
            $sameStudent = SidangTaRegistration::where('student_number', $registration->student_number)
                ->orderBy('id')->lockForUpdate()->get();
            $locked = $sameStudent->firstWhere('id', $registration->id);
            abort_unless($locked && $locked->lock_version === $version, 409, 'Pengajuan berubah. Muat ulang sebelum meninjau.');
            abort_unless($locked->requirements_version === 2, 409, 'Versi persyaratan pengajuan tidak sesuai.');
            abort_unless($locked->status === $expected, 422, 'Status pengajuan tidak sesuai untuk dibuka kembali.');
            abort_if($sameStudent->contains(fn ($other) => $other->id !== $locked->id
                && in_array($other->status, ['submitted', 'needs_review'], true)), 409,
                'Mahasiswa sudah memiliki pengajuan aktif lain.');
            if ($message = SidangTaDraftAccess::newRegistrationBlocker($locked->student_number)) {
                abort(409, $message);
            }
            $locked->status = 'submitted';
            $locked->reviewed_by = null;
            $locked->reviewed_at = null;
            $locked->lock_version++;
            $locked->save();
            $locked->logAction('reopened', $expected, 'submitted', 'Pengajuan dibuka kembali untuk peninjauan ulang.', $user->id);
            $retired = [];
            foreach ($drafts as $draft) {
                $retired = array_merge($retired, $draft->documents()->whereNull('source_document_id')->pluck('file_path')->all());
                $draft->delete();
            }
            DB::afterCommit(function () use ($retired) {
                foreach (array_unique($retired) as $path) {
                    try {
                        if (SidangTaRegistrationDocument::where('file_path', $path)->exists()
                            || SidangTaRegistrationDraftDocument::where('file_path', $path)->exists()) {
                            continue;
                        }
                        if (! Storage::disk('local')->delete($path)) {
                            Log::warning('Cleanup draft lama saat buka kembali perlu diulang.', ['path' => $path]);
                        }
                    } catch (Throwable $exception) {
                        Log::warning('Cleanup draft lama saat buka kembali gagal.', ['path' => $path, 'error' => $exception->getMessage()]);
                    }
                }
            });

            return $locked;
        }, 3);
    }

    public function changeListStatus(User $user, SidangTaRegistration $registration, int $version, string $status, ?string $notes): void
    {
        abort_unless($user->can('review-sidang-ta'), 403);
        abort_unless($registration->lock_version === $version, 409, 'Pengajuan berubah. Muat ulang sebelum meninjau.');
        abort_unless(in_array($registration->status, ['submitted', 'needs_review', 'rejected'], true), 422,
            'Batalkan persetujuan dari halaman Tinjau terlebih dahulu.');
        if ($status === $registration->status) {
            return;
        }
        if ($status === 'submitted' || $registration->status === 'rejected') {
            $registration = $this->returnToReview($user, $registration, $version, $registration->status);
            $version = $registration->lock_version;
        }
        if ($status !== 'submitted') {
            $this->decide($user, $registration, $version, $status, $notes, allowRevisionState: true);
        }
    }

    public function decide(User $user, SidangTaRegistration $registration, int $version,
        string $action, ?string $notes, bool $allowRevisionState = false): SidangTaRegistration
    {
        abort_unless($user->can('review-sidang-ta'), 403);
        abort_unless(in_array($action, ['approved', 'needs_review', 'rejected'], true), 422);
        $notes = trim($notes ?? '');
        $notes = $notes === '' ? null : $notes;
        if (in_array($action, ['needs_review', 'rejected'], true) && $notes === null) {
            throw ValidationException::withMessages(['review_notes' => 'Isi catatan revisi atau penolakan.']);
        }

        return DB::transaction(function () use ($user, $registration, $version, $action, $notes, $allowRevisionState) {
            $locked = $this->locked($registration, $version, $allowRevisionState ? ['submitted', 'needs_review'] : ['submitted']);
            if ($action === 'needs_review') {
                SidangTaRevisionContract::assertCanRequest($locked);
            }
            if ($action === 'approved') {
                SidangTaDraftAccess::ensureCanRegister($locked->student_number);
                $locked->setRelation('documents', $locked->documents()->lockForUpdate()->get());
                $blockers = Eligibility::blockers($locked);
                if ($blockers !== []) {
                    throw ValidationException::withMessages(['documents' => 'Persetujuan belum dapat dilakukan: '.implode('; ', $blockers)]);
                }
            }
            $old = $locked->status;
            $locked->status = $action;
            $locked->review_notes = $notes;
            $locked->reviewed_by = $user->id;
            $locked->reviewed_at = now();
            $locked->lock_version++;
            $locked->save();
            $locked->logAction($action, $old, $action, $notes, $user->id);

            return $locked;
        }, 3);
    }
}
