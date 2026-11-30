<?php

namespace App\Services;

use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDocument;
use App\Models\GraduationRegistrationDraft;
use App\Models\Student;
use App\Models\User;
use App\Support\GraduationRequirements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GraduationReviewService
{
    private function locked(GraduationRegistration $registration, int $version): GraduationRegistration
    {
        // Match finalization's lock order so student submissions and staff decisions serialize.
        Student::where('student_number', $registration->student_number)->lockForUpdate()->firstOrFail();
        $locked = GraduationRegistration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
        abort_unless((int) $locked->lock_version === $version, 409, 'Pengajuan berubah. Muat ulang sebelum meninjau.');
        abort_unless((int) $locked->requirements_version === 2, 409, 'Gunakan alur peninjauan pengajuan lama.');
        abort_unless($locked->status === 'submitted', 422, 'Peninjauan terkunci karena pengajuan sedang direvisi atau sudah diputuskan.');
        $locked->setRelation('documents', $locked->documents()->orderBy('id')->lockForUpdate()->get());

        return $locked;
    }

    private function authorize(User $user): void
    {
        abort_unless($user->can('graduation_registration_review'), 403);
    }

    private function log(GraduationRegistration $registration, User $actor, string $action,
        string $from, ?string $notes, array $metadata): void
    {
        $registration->logs()->create(['action' => $action, 'from_status' => $from,
            'to_status' => $registration->status, 'notes' => $notes, 'metadata' => $metadata,
            'performed_by' => $actor->id, 'performed_at' => now()]);
    }

    public function markDocument(User $user, GraduationRegistrationDocument $document, array $data): GraduationRegistration
    {
        $this->authorize($user);
        $values = Validator::make($data, ['version' => ['required', 'integer', 'min:0'],
            'status' => ['required', Rule::in(['pending', 'verified', 'rejected'])],
            'notes' => ['nullable', 'string', 'max:2000']])->validate();
        $notes = trim($values['notes'] ?? '') ?: null;
        if ($values['status'] === 'rejected' && $notes === null) {
            throw ValidationException::withMessages(['notes' => 'Isi catatan perbaikan dokumen.']);
        }

        return DB::transaction(function () use ($user, $document, $values, $notes) {
            $locked = $this->locked($document->registration()->firstOrFail(), (int) $values['version']);
            $doc = $locked->documents->firstWhere('id', $document->id);
            abort_unless($doc, 404);
            $types = GraduationRequirements::documentTypes($locked->submitted_payload ?? [], $locked->academic_snapshot ?? []);
            abort_unless(array_key_exists($doc->document_type, $types), 422, 'Dokumen tidak berlaku untuk pengajuan ini.');
            if ($values['status'] === 'verified' && ! Storage::disk($doc->storage_disk ?: 'public')->exists($doc->file_path)) {
                throw ValidationException::withMessages(['document' => 'Berkas tidak ditemukan. Minta unggahan ulang.']);
            }
            $before = ['status' => $doc->status, 'notes' => $doc->notes];
            $doc->forceFill(['status' => $values['status'], 'notes' => $notes])->save();
            $locked->forceFill(['lock_version' => $locked->lock_version + 1,
                'reviewed_by' => $user->id, 'reviewed_at' => now()])->save();
            $this->log($locked, $user, 'document_'.$values['status'], $locked->status, $notes,
                ['document_id' => $doc->id, 'document_type' => $doc->document_type,
                    'before' => $before, 'after' => ['status' => $doc->status, 'notes' => $doc->notes]]);

            return $locked->fresh(['documents', 'logs.performer']);
        }, 3);
    }

    public function decide(User $user, GraduationRegistration $registration, array $data): GraduationRegistration
    {
        $this->authorize($user);
        $values = Validator::make($data, ['version' => ['required', 'integer', 'min:0'],
            'status' => ['required', Rule::in(['approved', 'needs_review', 'rejected'])],
            'review_notes' => ['nullable', 'string', 'max:2000'],
            'is_free_of_sanction' => ['sometimes', 'boolean'],
            'cumlaude_verified_by_admin' => ['sometimes', 'boolean']])->validate();
        $notes = trim($values['review_notes'] ?? '') ?: null;
        if ($values['status'] !== 'approved' && $notes === null) {
            throw ValidationException::withMessages(['review_notes' => 'Isi alasan revisi atau penolakan.']);
        }

        return DB::transaction(function () use ($user, $registration, $values, $notes) {
            $locked = $this->locked($registration, (int) $values['version']);
            if ($values['status'] === 'needs_review') {
                $locked->setRelation('period', $locked->period()->lockForUpdate()->first());
                if ($errors = $this->revisionBlockers($locked)) {
                    throw ValidationException::withMessages($errors);
                }
            }
            if ($values['status'] === 'approved') {
                $this->assertApprovable($locked, $values);
            }
            $old = $locked->status;
            $attributes = ['status' => $values['status'], 'review_notes' => $notes,
                'reviewed_by' => $user->id, 'reviewed_at' => now(), 'lock_version' => $locked->lock_version + 1];
            if ($values['status'] === 'approved') {
                $attributes['is_free_of_sanction'] = true;
                $attributes['cumlaude_verified_by_admin'] = (bool) ($values['cumlaude_verified_by_admin'] ?? false);
            }
            $locked->forceFill($attributes)->save();
            $this->log($locked, $user, $values['status'], $old, $notes, [
                'is_free_of_sanction' => (bool) $locked->is_free_of_sanction,
                'cumlaude_verified_by_admin' => (bool) $locked->cumlaude_verified_by_admin,
                'article_plagiarism_percent' => $locked->article_plagiarism_percent,
            ]);

            return $locked->fresh(['documents', 'logs.performer']);
        }, 3);
    }

    public function revisionBlockers(GraduationRegistration $registration): array
    {
        if ($registration->period && ! $registration->period->revisionIsOpen()) {
            return ['status' => 'Jadwal verifikasi berkas sedang ditutup. Periksa pengaturan periode sebelum meminta revisi.'];
        }

        $errors = [];
        $hasRejected = false;
        $types = GraduationRequirements::documentTypes($registration->submitted_payload ?? [], $registration->academic_snapshot ?? []);
        foreach ($types as $type => $label) {
            $doc = $registration->documents->firstWhere('document_type', $type);
            if ($doc?->status === 'rejected') {
                $hasRejected = true;
            } elseif ($doc?->status !== 'verified' || ! Storage::disk($doc->storage_disk ?: 'public')->exists($doc->file_path)) {
                $errors['documents.'.$type] = $label.' perlu diverifikasi atau ditandai untuk diperbaiki.';
            }
        }
        if (! $hasRejected) {
            $errors['documents'] = 'Tandai setidaknya satu dokumen yang perlu diperbaiki.';
        }

        return $errors;
    }

    public function reviewWindowBlocker(GraduationRegistration $registration): ?string
    {
        $period = $registration->period;
        if (! $period?->revisionIsConfigured()) {
            return 'Lengkapi tanggal mulai dan selesai Verifikasi Berkas pada Kelola Periode.';
        }
        if (! $period->is_revision_active) {
            return 'Aktifkan Verifikasi Berkas pada Kelola Periode.';
        }
        if ($period->revisionHasExpired()) {
            return 'Verifikasi Berkas telah berakhir. Perpanjang tanggal verifikasi pada Kelola Periode.';
        }
        if (! $period->revisionIsOpen()) {
            return 'Verifikasi Berkas belum dimulai. Tunggu jadwal dibuka atau sesuaikan tanggalnya.';
        }

        return null;
    }

    public function cancelApproval(User $user, GraduationRegistration $registration, int $version): GraduationRegistration
    {
        return $this->returnToReview($user, $registration, $version, 'approved');
    }

    public function reopenRejected(User $user, GraduationRegistration $registration, int $version): GraduationRegistration
    {
        return $this->returnToReview($user, $registration, $version, 'rejected');
    }

    private function returnToReview(User $user, GraduationRegistration $registration, int $version, string $expectedStatus): GraduationRegistration
    {
        $this->authorize($user);

        return DB::transaction(function () use ($user, $registration, $version, $expectedStatus) {
            Student::where('student_number', $registration->student_number)->lockForUpdate()->first();
            $drafts = $expectedStatus === 'rejected'
                ? GraduationRegistrationDraft::where('source_registration_id', $registration->id)
                    ->where('status', 'active')->orderBy('id')->lockForUpdate()->get()
                : collect();
            $applications = GraduationRegistration::where('student_number', $registration->student_number)
                ->orderBy('id')->lockForUpdate()->get();
            $locked = $applications->firstWhere('id', $registration->id);
            abort_unless($locked && (int) $locked->lock_version === $version, 409, 'Pengajuan berubah. Muat ulang sebelum meninjau.');
            abort_unless((int) $locked->requirements_version === 2, 409, 'Gunakan alur peninjauan pengajuan lama.');
            abort_unless($locked->status === $expectedStatus, 422, 'Status pengajuan tidak sesuai untuk tindakan ini.');
            $locked->setRelation('period', $locked->period()->lockForUpdate()->first());
            if ($message = $this->reviewWindowBlocker($locked)) {
                throw ValidationException::withMessages(['action' => $message]);
            }
            abort_if($applications->contains(fn ($other) => $other->id !== $locked->id
                && in_array($other->status, ['submitted', 'needs_review'], true)), 409,
                'Mahasiswa sudah memiliki pengajuan aktif lain.');

            $locked->forceFill([
                'status' => 'submitted', 'reviewed_by' => null, 'reviewed_at' => null,
                'is_free_of_sanction' => false, 'cumlaude_verified_by_admin' => false,
                'lock_version' => $locked->lock_version + 1,
            ])->save();
            $action = $expectedStatus === 'approved' ? 'approval_cancelled' : 'reopened';
            $notes = $expectedStatus === 'approved'
                ? 'Persetujuan dibatalkan untuk peninjauan ulang. Verifikasi dokumen tetap tersimpan.'
                : 'Pengajuan dibuka kembali untuk peninjauan ulang.';
            $this->log($locked, $user, $action, $expectedStatus, $notes, []);

            foreach ($drafts as $draft) {
                $paths = $draft->documents()->whereNull('source_document_id')->get(['storage_disk', 'file_path']);
                $draft->delete();
                DB::afterCommit(function () use ($paths) {
                    foreach ($paths as $file) {
                        GraduationDraftService::removeUnused($file->storage_disk, $file->file_path);
                    }
                });
            }

            return $locked;
        }, 3);
    }

    public function approvalBlockers(GraduationRegistration $registration): array
    {
        $errors = [];
        $payload = $registration->submitted_payload ?? [];
        foreach (GraduationRequirements::documentTypes($payload, $registration->academic_snapshot ?? []) as $type => $label) {
            $doc = $registration->documents->firstWhere('document_type', $type);
            if (! $doc || $doc->status !== 'verified'
                || ! Storage::disk($doc->storage_disk ?: 'public')->exists($doc->file_path)) {
                $errors['documents.'.$type] = $label.' harus tersedia dan terverifikasi.';
            }
        }
        foreach (['book_plagiarism_percent' => 'buku TA', 'article_plagiarism_percent' => 'artikel ilmiah'] as $field => $label) {
            if ((float) $registration->{$field} > GraduationRequirements::MAX_PLAGIARISM) {
                $errors[$field] = 'Persentase plagiasi '.$label.' maksimal '.GraduationRequirements::MAX_PLAGIARISM.'%.';
            }
        }

        return $errors;
    }

    private function assertApprovable(GraduationRegistration $registration, array $values): void
    {
        $errors = $this->approvalBlockers($registration);
        if (! ($values['is_free_of_sanction'] ?? false)) {
            $errors['is_free_of_sanction'] = 'Konfirmasi mahasiswa bebas sanksi.';
        }
        if (($registration->submitted_payload['honors_predicate'] ?? $registration->honors_predicate ?? 'none') !== 'none'
            && ! ($values['cumlaude_verified_by_admin'] ?? false)) {
            $errors['cumlaude_verified_by_admin'] = 'Verifikasi persyaratan predikat terlebih dahulu.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public function updatePlagiarism(User $user, GraduationRegistration $registration, array $data): GraduationRegistration
    {
        $this->authorize($user);
        $values = Validator::make($data, ['version' => ['required', 'integer', 'min:0'],
            'article_plagiarism_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'reason' => ['required', 'string', 'max:2000']])->validate();
        $reason = trim($values['reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Isi alasan koreksi hasil pemeriksaan manual.']);
        }

        return DB::transaction(function () use ($user, $registration, $values, $reason) {
            $locked = $this->locked($registration, (int) $values['version']);
            $before = $locked->article_plagiarism_percent;
            $locked->forceFill(['article_plagiarism_percent' => $values['article_plagiarism_percent'],
                'lock_version' => $locked->lock_version + 1, 'reviewed_by' => $user->id, 'reviewed_at' => now()])->save();
            $this->log($locked, $user, 'article_plagiarism_corrected', $locked->status, $reason,
                ['field' => 'article_plagiarism_percent', 'before' => $before, 'after' => $locked->article_plagiarism_percent]);

            return $locked->fresh(['documents', 'logs.performer']);
        }, 3);
    }
}
