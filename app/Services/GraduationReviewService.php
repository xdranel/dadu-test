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
    public function canReviewStatus(GraduationRegistration $registration): bool
    {
        return $registration->execution_result === 'pending'
            && ($registration->status === 'submitted'
                || ($registration->status === 'needs_review' && ! $registration->period?->revisionIsOpen()));
    }

    private function locked(GraduationRegistration $registration, int $version, array $allowedStatuses = ['submitted']): GraduationRegistration
    {
        // Match finalization's lock order so student submissions and staff decisions serialize.
        Student::where('student_number', $registration->student_number)->lockForUpdate()->firstOrFail();
        $locked = GraduationRegistration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
        abort_unless((int) $locked->lock_version === $version, 409, 'Pengajuan berubah. Muat ulang sebelum meninjau.');
        abort_unless((int) $locked->requirements_version === 2, 409, 'Gunakan alur peninjauan pengajuan lama.');
        abort_unless((in_array($locked->status, $allowedStatuses, true) || $this->canReviewStatus($locked)) && $locked->execution_result === 'pending', 422, 'Peninjauan terkunci karena pengajuan sedang direvisi atau sudah diputuskan.');
        $locked->setRelation('documents', $locked->documents()->orderBy('id')->lockForUpdate()->get());

        return $locked;
    }

    private function authorize(User $user): void
    {
        abort_unless($user->can(['graduation_registration_review', 'edit-graduation-payment']), 403);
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

            return $locked->fresh(['documents', 'logs' => fn ($logs) => $logs->registrationReview()->with('performer')]);
        }, 3);
    }

    public function changeListStatus(User $user, GraduationRegistration $registration, int $version, string $status, ?string $notes): void
    {
        $this->authorize($user);
        abort_unless((int) $registration->lock_version === $version, 409, 'Pengajuan berubah. Muat ulang sebelum meninjau.');
        abort_unless((int) $registration->requirements_version === 2 && $registration->execution_result === 'pending'
            && in_array($registration->status, ['submitted', 'needs_review', 'rejected'], true), 422,
            'Perubahan harus ditinjau dari detail pengajuan.');
        if ($status === $registration->status) {
            return;
        }
        if ($status === 'submitted' || $registration->status === 'rejected') {
            $registration = $this->returnToReview($user, $registration, $version, $registration->status);
            $version = $registration->lock_version;
        }
        if ($status !== 'submitted') {
            $this->decide($user, $registration, [
                'status' => $status, 'version' => $version, 'review_notes' => $notes,
            ], allowRevisionState: true);
        }
    }

    public function decide(User $user, GraduationRegistration $registration, array $data, bool $allowRevisionState = false): GraduationRegistration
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

        return DB::transaction(function () use ($user, $registration, $values, $notes, $allowRevisionState) {
            $locked = $this->locked($registration, (int) $values['version'], $allowRevisionState ? ['submitted', 'needs_review'] : ['submitted']);
            if ($values['status'] === 'needs_review') {
                if ($errors = $this->revisionBlockers($locked)) {
                    throw ValidationException::withMessages($errors);
                }
            }
            if ($values['status'] === 'approved') {
                app(GraduationDraftService::class)->ensureNotApproved($locked->student_number);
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
                'book_plagiarism_percent' => $locked->book_plagiarism_percent,
                'article_plagiarism_percent' => $locked->article_plagiarism_percent,
            ]);

            return $locked->fresh(['documents', 'logs' => fn ($logs) => $logs->registrationReview()->with('performer')]);
        }, 3);
    }

    public function revisionBlockers(GraduationRegistration $registration): array
    {
        $errors = [];
        $hasRevisionDocument = false;
        $types = GraduationRequirements::documentTypes($registration->submitted_payload ?? [], $registration->academic_snapshot ?? []);
        foreach ($types as $type => $label) {
            $doc = $registration->documents->firstWhere('document_type', $type);
            if ($doc?->status === 'rejected' || (! $doc && GraduationRequirements::documentStep($type) === 3)) {
                // A predicate correction can introduce a required file the student has never uploaded.
                $hasRevisionDocument = true;
            } elseif ($doc?->status !== 'verified' || ! Storage::disk($doc->storage_disk ?: 'public')->exists($doc->file_path)) {
                $errors['documents.'.$type] = $label.' perlu diverifikasi atau ditandai untuk diperbaiki.';
            }
        }
        if (! $hasRevisionDocument) {
            $errors['documents'] = 'Tandai setidaknya satu dokumen yang perlu diperbaiki.';
        }

        return $errors;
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
            $drafts = $expectedStatus !== 'approved'
                ? GraduationRegistrationDraft::where('source_registration_id', $registration->id)
                    ->where('status', 'active')->orderBy('id')->lockForUpdate()->get()
                : collect();
            $applications = GraduationRegistration::where('student_number', $registration->student_number)
                ->orderBy('id')->lockForUpdate()->get();
            $locked = $applications->firstWhere('id', $registration->id);
            abort_unless($locked && (int) $locked->lock_version === $version, 409, 'Pengajuan berubah. Muat ulang sebelum meninjau.');
            abort_unless((int) $locked->requirements_version === 2, 409, 'Gunakan alur peninjauan pengajuan lama.');
            abort_unless($locked->status === $expectedStatus, 422, 'Status pengajuan tidak sesuai untuk tindakan ini.');
            abort_unless($locked->execution_result === 'pending', 422, 'Batalkan hasil di Review Pelaksanaan Yudisium terlebih dahulu.');
            abort_if($applications->contains(fn ($other) => $other->id !== $locked->id
                && in_array($other->status, ['submitted', 'needs_review'], true)), 409,
                'Mahasiswa sudah memiliki pengajuan aktif lain.');
            if ($expectedStatus !== 'approved') {
                app(GraduationDraftService::class)->ensureNotApproved($locked->student_number);
            }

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
        $fields = array_intersect(['book_plagiarism_percent', 'article_plagiarism_percent'], array_keys($data));
        if (count($fields) !== 1) {
            throw ValidationException::withMessages(['plagiarism' => 'Pilih satu hasil plagiasi untuk dikoreksi.']);
        }
        $field = reset($fields);
        $values = Validator::make($data, ['version' => ['required', 'integer', 'min:0'],
            $field => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'reason' => ['required', 'string', 'max:2000']], [
                'version.*' => 'Versi pengajuan tidak valid. Muat ulang halaman.',
                $field.'.*' => 'Isi persentase dari 0 sampai 100 dengan maksimal dua angka desimal.',
                'reason.required' => 'Isi alasan koreksi hasil pemeriksaan manual.',
                'reason.*' => 'Alasan koreksi harus berupa teks dengan maksimal 2.000 karakter.',
            ])->validate();
        $reason = trim($values['reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Isi alasan koreksi hasil pemeriksaan manual.']);
        }

        return DB::transaction(function () use ($user, $registration, $values, $field, $reason) {
            $locked = $this->locked($registration, (int) $values['version']);
            $before = $locked->{$field};
            $locked->forceFill([$field => $values[$field],
                'lock_version' => $locked->lock_version + 1, 'reviewed_by' => $user->id, 'reviewed_at' => now()])->save();
            $this->log($locked, $user, str_replace('_percent', '_corrected', $field), $locked->status, $reason,
                ['field' => $field, 'before' => $before, 'after' => $locked->{$field}]);

            return $locked->fresh(['documents', 'logs' => fn ($logs) => $logs->registrationReview()->with('performer')]);
        }, 3);
    }

    public function updatePredicate(User $user, GraduationRegistration $registration, array $data): GraduationRegistration
    {
        $this->authorize($user);
        $version = Validator::make($data, ['version' => ['required', 'integer', 'min:0']], [
            'version.*' => 'Versi pengajuan tidak valid. Muat ulang halaman.',
        ])->validate()['version'];

        return DB::transaction(function () use ($user, $registration, $data, $version) {
            $locked = $this->locked($registration, (int) $version);
            $payload = $locked->submitted_payload ?? [];
            $admission = $locked->academic_snapshot ?? [];
            $expanded = $admission['expanded_requirements'] ?? false;
            $current = $admission['current_requirements'] ?? false;
            $fields = GraduationRequirements::fields(3);
            $before = array_intersect_key($payload, $fields);
            $candidate = array_replace($before, array_intersect_key($data, $fields));
            $rules = GraduationRequirements::scalarRules(3, $candidate, true, $expanded, $current);
            if (GraduationRequirements::visible('scholar_url', $candidate)
                && (! isset($rules['scholar_url']) || ($before['scholar_url'] ?? null) !== ($candidate['scholar_url'] ?? null))) {
                $rules['scholar_url'] = GraduationRequirements::scalarRules(3, $candidate, complete: $expanded)['scholar_url'];
            }
            $messages = GraduationRequirements::messages();
            foreach (array_keys($rules) as $field) {
                $messages[$field.'.required'] = ':attribute wajib diisi.';
                $messages[$field.'.*'] = ':attribute tidak valid.';
            }
            $after = GraduationRequirements::normalize(Validator::make($candidate, $rules,
                $messages, GraduationRequirements::attributes())->validate());

            $locked->forceFill([
                'submitted_payload' => $after + array_diff_key($payload, $fields),
                'honors_predicate' => $after['honors_predicate'],
                'predicate_criteria' => $after['predicate_criteria'] ?? null,
                'predicate_umkm_partner' => $after['partner_name'] ?? null,
                'predicate_competition_level' => $after['competition_level'] ?? null,
                'predicate_journal_index' => $after['journal_index'] ?? null,
                'cumlaude_verified_by_admin' => false,
                'lock_version' => $locked->lock_version + 1,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ])->save();
            $this->log($locked, $user, 'predicate_corrected', $locked->status, null, ['before' => $before, 'after' => $after]);

            return $locked;
        }, 3);
    }
}
