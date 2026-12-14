<?php

namespace App\Services;

use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDocument;
use App\Models\GraduationRegistrationDraft;
use App\Models\GraduationRegistrationDraftDocument;
use App\Models\Student;
use App\Models\User;
use App\Support\GraduationRequirements as Requirements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

class GraduationDraftService
{
    public const ALREADY_APPROVED = 'Pengajuan Yudisium Anda sudah disetujui.';
    public const ALREADY_PASSED = 'Anda sudah dinyatakan lulus Yudisium. Riwayat pengajuan tetap dapat dilihat.';

    public function __construct(private SidangTaStudentContext $context, private GraduationAdmissionFacts $facts) {}

    public function studentFor(User $user): Student
    {
        return $this->context->studentFor($user);
    }

    public function isRegistrationOwner(User $user, string $studentNumber): bool
    {
        try {
            return $this->studentFor($user)->student_number === $studentNumber;
        } catch (ValidationException) {
            return false;
        }
    }

    public function approvedRegistration(string $studentNumber, bool $lock = false): ?GraduationRegistration
    {
        $registrations = GraduationRegistration::forStudent($studentNumber)->where(fn ($rows) => $rows
            ->where('execution_result', 'passed')->orWhere(fn ($approved) => $approved
                ->where('status', GraduationRegistration::STATUS_APPROVED)->where('execution_result', '!=', 'failed')));
        if ($lock) {
            $registrations->lockForUpdate();
        }

        return $registrations->orderByRaw("CASE WHEN execution_result = 'passed' THEN 0 ELSE 1 END")->latest('id')->first();
    }

    public function ensureNotApproved(string $studentNumber): void
    {
        $registration = $this->approvedRegistration($studentNumber, lock: true);
        abort_if($registration !== null, 409, $registration?->execution_result === 'passed' ? self::ALREADY_PASSED : self::ALREADY_APPROVED);
    }

    private function lastUnsuccessfulPeriod(string $studentNumber): ?GraduationPeriod
    {
        $priorPeriods = GraduationRegistration::forStudent($studentNumber)
            ->where(fn ($rows) => $rows->where('execution_result', 'failed')->orWhere('status', GraduationRegistration::STATUS_REJECTED))
            ->selectRaw('COALESCE(execution_period_id, graduation_period_id)');

        return GraduationPeriod::whereIn('id', $priorPeriods)->orderByDesc('open_at')->orderByDesc('id')->first();
    }

    public function availablePeriods(string $studentNumber, Collection $periods): Collection
    {
        if ($periods->isEmpty() || ! ($previous = $this->lastUnsuccessfulPeriod($studentNumber))) {
            return $periods;
        }

        return $periods->filter(fn ($period) => [$period->open_at, $period->id] > [$previous->open_at, $previous->id])->values();
    }

    private function ensureNewExecutionPeriod(string $studentNumber, GraduationPeriod $period): void
    {
        if ($this->availablePeriods($studentNumber, collect([$period]))->isEmpty()) {
            throw ValidationException::withMessages(['graduation_period_id' => 'Pengajuan Yudisium ditolak atau hasilnya Gagal. Pilih periode pendaftaran berikutnya.']);
        }
    }

    private function ensureStudentSemester(GraduationPeriod $period): void
    {
        if (! $period->isInStudentSemester()) {
            throw ValidationException::withMessages(['draft' => GraduationPeriod::INACTIVE_SEMESTER_MESSAGE]);
        }
    }

    public function admissionForDraft(Student $student, ?GraduationRegistrationDraft $draft, ?GraduationRegistration $source = null): array
    {
        $admission = $this->facts->forStudent($student) + ['current_requirements' => true];
        if ($draft?->source_registration_id !== null) {
            $source ??= $draft->sourceRegistration;
            $admission['expanded_requirements'] = $source?->academic_snapshot['expanded_requirements'] ?? false;
            $admission['current_requirements'] = $source?->academic_snapshot['current_requirements'] ?? false;
        }

        return $admission;
    }

    public function owned(User $user, GraduationRegistrationDraft $draft): Student
    {
        abort_unless((string) $draft->owner_user_id === (string) $user->id, 403);
        $student = $this->studentFor($user);
        abort_unless($draft->student_number === $student->student_number, 403);

        return $student;
    }

    private function locked(User $user, GraduationRegistrationDraft $draft): array
    {
        $student = $this->owned($user, $draft);
        $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();
        $draft = GraduationRegistrationDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
        $this->owned($user, $draft);
        $source = $draft->source_registration_id === null ? null : GraduationRegistration::whereKey($draft->source_registration_id)->lockForUpdate()->firstOrFail();
        $period = GraduationPeriod::whereKey($draft->graduation_period_id)->lockForUpdate()->firstOrFail();

        return [$student, $draft, $source, $period];
    }

    private function writable(User $user, GraduationRegistrationDraft $draft, ?GraduationRegistration $source, GraduationPeriod $period, int $version): void
    {
        abort_unless($user->can($source ? 'graduation_registration_update' : 'graduation_registration_create'), 403);
        abort_unless($draft->status === 'active', 409, 'Draft tidak lagi aktif.');
        abort_unless($draft->version === $version, 409, 'Draft berubah. Muat ulang sebelum menyimpan.');
        $this->ensureNotApproved($draft->student_number);
        $this->ensureStudentSemester($period);
        if ($source) {
            abort_unless($source->requirements_version === 2 && $source->student_number === $draft->student_number
                && (int) $source->graduation_period_id === (int) $draft->graduation_period_id, 409, 'Referensi revisi tidak sesuai.');
            abort_unless($source->status === 'needs_review' && $source->execution_result !== 'failed' && $source->lock_version === $draft->source_version, 409, 'Pengajuan berubah. Muat ulang pengajuan asal.');
            if (! $period->revisionIsOpen()) {
                throw ValidationException::withMessages(['draft' => 'Revisi tidak dapat disimpan atau dikirim di luar jadwal verifikasi aktif.']);
            }
        } else {
            $this->ensureNewExecutionPeriod($draft->student_number, $period);
            if (! $period->isOpen()) {
                throw ValidationException::withMessages(['draft' => 'Pendaftaran periode ini sudah ditutup atau belum dibuka.']);
            }
        }
    }

    public function start(User $user, array $values): GraduationRegistrationDraft
    {
        abort_unless($user->can('graduation_registration_create'), 403);
        $student = $this->studentFor($user);

        return DB::transaction(function () use ($user, $student, $values) {
            $student = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $this->ensureNotApproved($student->student_number);
            abort_if(GraduationRegistration::where('student_number', $student->student_number)->whereIn('status', ['submitted', 'needs_review'])->where('execution_result', '!=', 'failed')->exists(), 409, 'Anda masih memiliki pengajuan aktif.');
            $existing = GraduationRegistrationDraft::where('student_number', $student->student_number)->where('status', 'active')->whereNull('source_registration_id')->lockForUpdate()->first();
            if ($existing) {
                $this->owned($user, $existing);
                $period = $existing->period()->firstOrFail();
                $this->ensureStudentSemester($period);
                $this->ensureNewExecutionPeriod($student->student_number, $period);

                return $existing;
            }
            $period = GraduationPeriod::whereKey($values['graduation_period_id'])->lockForUpdate()->firstOrFail();
            $this->ensureNewExecutionPeriod($student->student_number, $period);
            if (! $period->isInStudentSemester() || ! $period->isOpen()) {
                throw ValidationException::withMessages(['graduation_period_id' => 'Pilih periode pendaftaran yang masih terbuka.']);
            }
            $payload = Requirements::normalize(array_intersect_key($values, array_flip(Requirements::payloadKeys())) + ['honors_predicate' => 'none']);
            Validator::make($payload, Requirements::scalarRules(1, $payload), Requirements::messages(), Requirements::attributes())->validate();

            return GraduationRegistrationDraft::create(['owner_user_id' => $user->id, 'student_number' => $student->student_number,
                'graduation_period_id' => $period->id, 'payload' => $payload]);
        }, 3);
    }

    public function startRevision(User $user, GraduationRegistration $registration): GraduationRegistrationDraft
    {
        abort_unless($user->can('graduation_registration_update'), 403);
        $student = $this->studentFor($user);
        abort_unless($student->student_number === $registration->student_number, 403);

        return DB::transaction(function () use ($user, $student, $registration) {
            Student::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $this->ensureNotApproved($student->student_number);
            $existing = GraduationRegistrationDraft::where('source_registration_id', $registration->id)->where('status', 'active')->lockForUpdate()->first();
            $source = GraduationRegistration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
            abort_unless($source->requirements_version === 2 && $source->status === 'needs_review' && $source->execution_result !== 'failed', 409, 'Pengajuan ini tidak sedang diminta revisi.');
            $period = $source->period()->lockForUpdate()->firstOrFail();
            $this->ensureStudentSemester($period);
            if (! $period->revisionIsOpen()) {
                throw ValidationException::withMessages(['draft' => 'Revisi belum dibuka, dinonaktifkan, atau telah berakhir.']);
            }
            if ($existing) {
                $this->owned($user, $existing);
                abort_unless($existing->source_version === $source->lock_version, 409, 'Buang draft revisi lama dan muat ulang pengajuan.');

                return $existing;
            }
            $payload = $source->submitted_payload ?? [];
            $draft = GraduationRegistrationDraft::create(['owner_user_id' => $user->id, 'student_number' => $student->student_number,
                'graduation_period_id' => $source->graduation_period_id, 'source_registration_id' => $source->id,
                'source_version' => $source->lock_version, 'payload' => $payload]);
            foreach ($source->documents()->get() as $document) {
                $draft->documents()->create(array_intersect_key($document->getAttributes(), array_flip([
                    'document_type', 'file_name', 'file_path', 'file_size', 'file_type', 'storage_disk'])) + ['source_document_id' => $document->id]);
            }

            return $draft;
        }, 3);
    }

    public function editableTypes(GraduationRegistrationDraft $draft, array $admission): array
    {
        $required = Requirements::documentTypes($draft->payload ?? [], $admission);
        if ($draft->source_registration_id === null) {
            return array_keys($required);
        }
        $source = $draft->sourceRegistration()->firstOrFail();
        $docs = $source->documents()->get()->keyBy('document_type');

        return array_values(array_filter(array_keys($required), fn ($key) => ! $docs->has($key) || $docs->get($key)->status === 'rejected'));
    }

    public function mutableFields(GraduationRegistrationDraft $draft): array
    {
        if ($draft->source_registration_id === null) {
            return Requirements::payloadKeys();
        }
        $fields = ['student_phone', 'parent_phone', 'personal_email'];
        $rejected = $draft->sourceRegistration->documents()->where('status', 'rejected')->pluck('document_type')->all();
        if (in_array('ithenticate_book_result', $rejected, true)) {
            $fields[] = 'book_plagiarism_percent';
        }
        if (in_array('ithenticate_journal_result', $rejected, true)) {
            $fields[] = 'article_plagiarism_percent';
        }
        if (array_intersect($rejected, ['diploma_biodata_statement', 'diploma_biodata_form', 'pdm_submission_proof'])) {
            $fields = array_merge($fields, ['diploma_biodata_accurate', 'pdm_submission_date']);
        }

        return $fields;
    }

    public function save(User $user, GraduationRegistrationDraft $draft, int $step, int $version, array $values, array $files = []): GraduationRegistrationDraft
    {
        $this->owned($user, $draft);

        return DB::transaction(function () use ($user, $draft, $step, $version, $values, $files) {
            [$student,$draft,$source,$period] = $this->locked($user, $draft);
            $this->writable($user, $draft, $source, $period, $version);
            $admission = $this->admissionForDraft($student, $draft, $source);
            if ($step > 1 && $step > ($this->firstIncomplete($draft, $admission) ?? 3)) {
                throw ValidationException::withMessages(['step' => 'Selesaikan tahap sebelumnya terlebih dahulu.']);
            }

            $patch = array_intersect_key($values, Requirements::fields($step));
            $payload = Requirements::normalize(array_replace($draft->payload ?? [], $patch));
            $current = $admission['current_requirements'] || ($step === 1 && ($patch['personal_email'] ?? null) !== null
                && $patch['personal_email'] !== ($draft->payload['personal_email'] ?? null));
            $rules = Requirements::scalarRules($step, $payload, expanded: $admission['expanded_requirements'], current: $current);
            Validator::make($payload, $rules, Requirements::messages(), Requirements::attributes())->validate();
            if ($source) {
                $before = Requirements::normalize($draft->payload ?? []);
                $mutable = $this->mutableFields($draft);
                foreach ($patch as $key => $value) {
                    if (! in_array($key, $mutable, true) && ($payload[$key] ?? null) != ($before[$key] ?? null)) {
                        throw ValidationException::withMessages([$key => 'Data ini terkunci selama revisi. Perbaiki dokumen yang diminta.']);
                    }
                }
            }
            $draft->payload = $payload;
            $allowed = $this->editableTypes($draft, $admission);
            $retired = [];
            foreach ($files as $type => $file) {
                if (! isset(Requirements::allDocumentLabels()[$type]) || Requirements::documentStep($type) !== $step || ! in_array($type, $allowed, true)) {
                    throw ValidationException::withMessages(['documents.'.$type => 'Dokumen ini tidak diminta atau tidak dapat diganti pada tahap ini.']);
                }
                $acceptsImage = $type === 'conference_presentation_evidence';
                $mimes = $acceptsImage ? 'pdf,jpg,jpeg,png' : 'pdf';
                $field = 'documents.'.$type;
                Validator::make(['documents' => [$type => $file]], [$field => ['required', 'file', 'mimes:'.$mimes, 'max:10240']], [
                    $field.'.mimes' => $acceptsImage ? 'Unggah PDF, JPG, atau PNG yang valid.' : 'Unggah PDF yang valid.',
                    $field.'.max' => 'Ukuran file maksimal 10 MB.',
                ])->validate();
                try {
                    $path = $file->store('graduation/drafts/'.$draft->id, 'local');
                    if (! $path) {
                        throw new \RuntimeException('Storage returned false');
                    }
                } catch (Throwable $exception) {
                    Log::warning('Upload draft Yudisium gagal', ['exception' => $exception::class]);
                    throw ValidationException::withMessages(['documents.'.$type => 'Berkas gagal disimpan. Coba lagi atau hubungi petugas.']);
                }
                DB::afterRollBack(fn () => self::removeUnused('local', $path));
                $old = $draft->documents()->where('document_type', $type)->first();
                if ($old && $old->source_document_id === null) {
                    $retired[] = [$old->storage_disk, $old->file_path];
                }
                $draft->documents()->updateOrCreate(['document_type' => $type], ['file_name' => $file->getClientOriginalName(),
                    'file_path' => $path, 'file_size' => $file->getSize(), 'file_type' => strtolower($file->getClientOriginalExtension()),
                    'storage_disk' => 'local', 'source_document_id' => null]);
            }
            $draft->version++;
            $draft->reviewed_version = null;
            $draft->save();
            DB::afterCommit(function () use ($retired) {
                foreach ($retired as [$disk,$path]) {
                    self::removeUnused($disk, $path);
                }
            });

            return $draft->fresh();
        }, 3);
    }

    private function completion(GraduationRegistrationDraft $draft, array $admission): array
    {
        $docs = $draft->documents()->get();
        $errors = Requirements::completionErrors($draft->payload ?? [], $admission, $docs);
        if ($draft->source_registration_id !== null) {
            foreach (Requirements::documentTypes($draft->payload ?? [], $admission) as $type => $label) {
                $doc = $docs->firstWhere('document_type', $type);
                if ($doc?->source_document_id && $doc->sourceDocument?->status === 'rejected') {
                    $errors['documents.'.$type] = 'Unggah perbaikan '.$label.'.';
                }
            }
        }

        return $errors;
    }

    public function review(User $user, GraduationRegistrationDraft $draft, int $version): GraduationRegistrationDraft
    {
        return DB::transaction(function () use ($user, $draft, $version) {
            [$student,$draft,$source,$period] = $this->locked($user, $draft);
            $this->writable($user, $draft, $source, $period, $version);
            $errors = $this->completion($draft, $this->admissionForDraft($student, $draft, $source));
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $draft->reviewed_version = $draft->version;
            $draft->save();

            return $draft;
        }, 3);
    }

    public function submit(User $user, GraduationRegistrationDraft $draft, int $version, bool $declaration): GraduationRegistration
    {
        return DB::transaction(function () use ($user, $draft, $version, $declaration) {
            [$student,$draft,$source,$period] = $this->locked($user, $draft);
            if ($draft->status === 'consumed') {
                return $draft->submittedRegistration()->firstOrFail();
            }
            $this->writable($user, $draft, $source, $period, $version);
            if (! $declaration) {
                throw ValidationException::withMessages(['declaration_accepted' => 'Setujui pernyataan sebelum mengirim pengajuan.']);
            }
            abort_unless($draft->reviewed_version === $draft->version, 409, 'Tinjau draft terbaru sebelum mengirim.');
            $other = GraduationRegistration::where('student_number', $student->student_number)->whereIn('status', ['submitted', 'needs_review'])->where('execution_result', '!=', 'failed');
            if ($source) {
                $other->whereKeyNot($source->id);
            }
            abort_if($other->exists(), 409, 'Anda masih memiliki pengajuan aktif lain.');
            $admission = $this->admissionForDraft($student, $draft, $source);
            $errors = $this->completion($draft, $admission);
            foreach ($admission['blockers'] as $key => $message) {
                $errors['eligibility.'.$key] = $message;
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $payload = $draft->payload ?? [];
            $project = $student->finalProject;
            Validator::make(['title' => $project?->thesis_title_id, 'english' => $project?->thesis_title_en], ['title' => 'nullable|string|max:500', 'english' => 'nullable|string|max:500'], ['*.max' => 'Judul TA dari data akademik melebihi panjang yang dapat disimpan. Hubungi petugas.'])->validate();
            $registration = $source ?? new GraduationRegistration;
            $oldStatus = $source?->status;
            $facts = $admission['facts'];
            $registration->fill(['requirements_version' => 2, 'graduation_period_id' => $period->id, 'graduation_period' => $period->name,
                'student_number' => $student->student_number, 'student_name' => $student->name, 'study_program' => $student->study_program,
                'student_phone' => $payload['student_phone'], 'parent_phone' => $payload['parent_phone'], 'personal_email' => $payload['personal_email'],
                'student_email' => $student->email, 'academic_advisor_name' => $student->academic_advisor,
                'thesis_title_id' => $project?->thesis_title_id, 'thesis_title_en' => $project?->thesis_title_en,
                'advisor_1_name' => $project?->advisor_1, 'advisor_2_name' => $project?->advisor_2,
                'examiner_1_name' => $project?->examiner_1, 'examiner_2_name' => $project?->examiner_2,
                'exam_date' => $project?->exam_date?->toDateString(), 'gpa' => $facts['gpa'], 'passed_credits' => $facts['passed_credits'],
                'payment_status' => $facts['graduation_payment_status'], 'tak_score' => $facts['tak_score'], 'eprt_score' => $admission['language']['score'], 'active_semester_db' => $student->active_semester,
                'thesis_grade_index' => $facts['thesis_grade'], 'failed_courses' => $facts['failed_courses'], 'retaken_courses' => $facts['retaken_courses'],
                'level_3_exam_status' => $facts['level_3_passed'] === true ? 'passed' : 'not_passed',
                'ibasila_photo_approval_status' => $facts['basila_approved'] === true ? 'approved' : 'pending',
                'revision_completion_date' => $payload['revision_completion_date'], 'has_title_change' => ! $payload['title_accurate'],
                'sk_update_status' => $payload['title_update_status'] ?? null, 'sk_update_submission_date' => $payload['title_update_date'] ?? null,
                'book_plagiarism_percent' => $source && ! in_array('book_plagiarism_percent', $this->mutableFields($draft), true) ? $source->book_plagiarism_percent : $payload['book_plagiarism_percent'],
                'article_plagiarism_percent' => $source && ! in_array('article_plagiarism_percent', $this->mutableFields($draft), true) ? $source->article_plagiarism_percent : $payload['article_plagiarism_percent'],
                'honors_predicate' => $payload['honors_predicate'], 'predicate_criteria' => $payload['predicate_criteria'] ?? null,
                'predicate_umkm_partner' => $payload['partner_name'] ?? null, 'predicate_competition_level' => $payload['competition_level'] ?? null,
                'predicate_journal_index' => $payload['journal_index'] ?? null, 'submitted_payload' => $payload, 'academic_snapshot' => $admission,
                'status' => 'submitted', 'submitted_by' => $user->id, 'submitted_at' => now(), 'reviewed_at' => null, 'reviewed_by' => null, 'review_notes' => null,
                'is_free_of_sanction' => false, 'cumlaude_verified_by_admin' => false, 'lock_version' => ($source?->lock_version ?? -1) + 1]);
            $registration->save();
            $student->update(['phone_number' => $payload['student_phone'], 'parent_phone_number' => $payload['parent_phone']]);
            $retired = [];
            $types = Requirements::documentTypes($payload, $admission);
            $draftDocs = $draft->documents()->lockForUpdate()->get();
            foreach ($types as $type => $label) {
                $doc = $draftDocs->firstWhere('document_type', $type);
                $old = $registration->documents()->where('document_type', $type)->lockForUpdate()->first();
                if ($doc->source_document_id !== null) {
                    abort_unless($old && $old->id === $doc->source_document_id && $old->file_path === $doc->file_path
                        && $old->storage_disk === $doc->storage_disk, 409, 'Referensi dokumen pengajuan telah berubah.');

                    continue;
                }
                if ($old) {
                    $retired[] = [$old->storage_disk, $old->file_path];
                }
                $registration->documents()->updateOrCreate(['document_type' => $type], array_intersect_key($doc->getAttributes(), array_flip([
                    'file_name', 'file_path', 'file_size', 'file_type', 'storage_disk'])) + ['status' => 'pending', 'notes' => null, 'uploaded_at' => now()]);
            }
            foreach ($registration->documents()->whereNotIn('document_type', array_keys($types))->where('status', '!=', 'verified')->get() as $old) {
                $retired[] = [$old->storage_disk, $old->file_path];
                $old->delete();
            }
            foreach ($draftDocs as $doc) {
                if ($doc->source_document_id === null && ! isset($types[$doc->document_type])) {
                    $retired[] = [$doc->storage_disk, $doc->file_path];
                }
            }
            $draft->documents()->delete();
            $draft->status = 'consumed';
            $draft->submitted_registration_id = $registration->id;
            $draft->save();
            $registration->logAction($source ? 'resubmitted' : 'submitted', $oldStatus, 'submitted', null, $user->id);
            DB::afterCommit(function () use ($retired) {
                foreach ($retired as [$disk,$path]) {
                    self::removeUnused($disk, $path);
                }
            });

            return $registration->fresh();
        }, 3);
    }

    public function destroy(User $user, GraduationRegistrationDraft $draft, ?int $version = null): void
    {
        DB::transaction(function () use ($user, $draft, $version) {
            [, $draft, $source] = $this->locked($user, $draft);
            abort_unless($user->can($source ? 'graduation_registration_update' : 'graduation_registration_create'), 403);
            abort_unless($draft->status === 'active', 409);
            if ($version !== null) {
                abort_unless($draft->version === $version, 409, 'Draft berubah. Muat ulang sebelum menghapus.');
            }
            $paths = $draft->documents()->whereNull('source_document_id')->get()->map(fn ($doc) => [$doc->storage_disk, $doc->file_path])->all();
            $draft->delete();
            DB::afterCommit(function () use ($paths) {
                foreach ($paths as [$disk,$path]) {
                    self::removeUnused($disk, $path);
                }
            });
        }, 3);
    }

    public function firstIncomplete(GraduationRegistrationDraft $draft, array $admission): ?int
    {
        $errors = $this->completion($draft, $admission);
        foreach ([1, 2, 3] as $step) {
            foreach (array_keys(Requirements::fields($step)) as $field) {
                if (isset($errors[$field])) {
                    return $step;
                }
            }
            foreach ($errors as $key => $value) {
                if (str_starts_with($key, 'documents.') && Requirements::documentStep(substr($key, 10)) === $step) {
                    return $step;
                }
            }
        }

        return null;
    }

    public static function removeUnused(?string $disk, string $path): void
    {
        $disk = $disk ?: 'local';
        try {
            if (GraduationRegistrationDocument::where('storage_disk',$disk)->where('file_path',$path)->exists()
                || GraduationRegistrationDraftDocument::where('storage_disk',$disk)->where('file_path',$path)->exists()) {
                return;
            }
            if (! Storage::disk($disk)->delete($path)) {
                Log::warning('Berkas Yudisium orphan gagal dihapus',['disk' => $disk, 'path' => $path]);
            }
        } catch (Throwable $exception) {
            Log::warning('Cleanup berkas Yudisium gagal',['disk' => $disk, 'path' => $path, 'exception' => $exception::class]);
        }
    }
}
