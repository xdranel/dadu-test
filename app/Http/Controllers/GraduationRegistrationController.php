<?php

namespace App\Http\Controllers;

use App\Exceptions\CampusDataGrabException;
use App\Http\Controllers\Admin\GraduationReviewController;
use App\Http\Requests\ReviewGraduationRegistrationRequest;
use App\Http\Requests\StoreGraduationRegistrationRequest;
use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDocument;
use App\Models\Student;
use App\Services\GraduationAdmissionFacts;
use App\Services\GraduationApplicationDeletion;
use App\Services\GraduationDataSyncService;
use App\Services\GraduationDraftService;
use App\Services\GraduationProgramAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GraduationRegistrationController extends Controller
{
    protected GraduationDataSyncService $syncService;

    public function __construct(GraduationDataSyncService $syncService)
    {
        $this->syncService = $syncService;
    }

    /**
     * List the authenticated student's own submissions.
     */
    public function index(Request $request)
    {
        return app(GraduationDraftController::class)->index($request);
    }

    /**
     * Show the create form, pre-filling data from the students table.
     * Also performs initial data sync from campus system.
     */
    public function create()
    {
        return app(GraduationDraftController::class)->create(request());
    }

    /**
     * Store a new registration (submit).
     */
    public function store(Request $request)
    {
        return redirect()->route('graduation-registrations.create')->with('info', 'Gunakan form bertahap untuk menyiapkan dan meninjau pengajuan Yudisium.');
    }

    /**
     * Show a student's own submission detail.
     */
    public function show(GraduationRegistration $graduation_registration)
    {
        if ((int) $graduation_registration->requirements_version === 2) {
            return app(GraduationDraftController::class)->receipt(request(), $graduation_registration);
        }

        $user = auth()->user();

        abort_unless($user->can(['graduation_registration_review', 'edit-graduation-payment'])
            || app(GraduationDraftService::class)->isRegistrationOwner($user, $graduation_registration->student_number),
            403, 'Anda tidak memiliki akses ke data ini.');

        $graduation_registration->load(['documents', 'logs' => fn ($logs) => $logs->registrationReview()->with('performer')]);
        $documentTypes = GraduationRegistration::DOCUMENT_TYPES;

        // Ambil data akademik otomatis kampus (untuk Panel Kanan)
        $eligibility = $this->syncService->checkEligibility($graduation_registration->student_number);
        $campusData = $eligibility['data'] ?? [];

        $canRevise = $graduation_registration->isEditable() && $user->can('graduation_registration_update')
            && ($graduation_registration->status !== 'needs_review' || $graduation_registration->period?->revisionIsOpen())
            && ($graduation_registration->period?->isInStudentSemester() ?? ! AcademicPeriod::query()->exists())
            && app(GraduationDraftService::class)->approvedRegistration($graduation_registration->student_number) === null;

        return view('graduation_registrations.show', [
            'registration' => $graduation_registration,
            'canRevise' => $canRevise,
            'documentTypes' => $documentTypes,
            'eligibility' => $eligibility,
            'campusData' => $campusData,
        ]);
    }

    public function history(Request $request, GraduationRegistration $graduation_registration)
    {
        $registration = $graduation_registration;
        abort_unless(app(GraduationDraftService::class)->isRegistrationOwner($request->user(), $registration->student_number), 403);
        $labels = [
            'submitted' => 'Pengajuan pendaftaran Yudisium dikirim',
            'resubmitted' => 'Pengajuan revisi dikirim',
            'needs_review' => 'Pengajuan diminta revisi',
            'revision_requested' => 'Pengajuan diminta revisi',
            'approved' => 'Pengajuan disetujui',
            'rejected' => 'Pengajuan ditolak',
        ];
        $events = $registration->logs()->whereIn('action', array_keys($labels))->get()
            ->map(static fn ($log) => [
                'action' => $log->action === 'revision_requested' ? 'needs_review' : $log->action,
                'label' => $labels[$log->action],
                'time' => $log->performed_at?->format('d/m/Y H:i'),
                'notes' => $log->notes,
                'actor' => \App\Support\ReviewHistoryActor::publicName($log->action, $log->performed_by !== null),
            ]);

        return $request->expectsJson() ? response()->json(['data' => $events])
            : view('graduation_registrations.history', compact('registration', 'events'));
    }

    /**
     * Show the edit form for a submitted/needs_review registration.
     */
    public function edit(GraduationRegistration $graduation_registration)
    {
        if ((int) $graduation_registration->requirements_version === 2) {
            return app(GraduationDraftController::class)->revisionPage(request(), $graduation_registration);
        }

        $studentNumber = $graduation_registration->student_number;
        abort_unless(app(GraduationDraftService::class)->isRegistrationOwner(auth()->user(), $studentNumber),
            403, 'Anda tidak memiliki akses ke data ini.');

        if (! $graduation_registration->isEditable() || $graduation_registration->execution_result === 'failed') {
            return redirect()->route('graduation-registrations.show', $graduation_registration)
                ->with('error', 'Pendaftaran ini tidak dapat diedit karena sudah dalam status '.$graduation_registration->status_label.'.');
        }

        if ($approved = app(GraduationDraftService::class)->approvedRegistration($studentNumber)) {
            return redirect()->route('graduation-registrations.show', $approved);
        }

        if (! ($graduation_registration->period?->isInStudentSemester() ?? ! AcademicPeriod::query()->exists())) {
            return to_route('graduation-registrations.show', $graduation_registration)->withErrors(['draft' => GraduationPeriod::INACTIVE_SEMESTER_MESSAGE]);
        }

        if ($graduation_registration->status === 'needs_review' && ! $graduation_registration->period?->revisionIsOpen()) {
            return to_route('graduation-registrations.show', $graduation_registration);
        }

        $student = Student::where('student_number', $studentNumber)->first();
        $documentTypes = GraduationRegistration::DOCUMENT_TYPES;
        $activePeriod = GraduationPeriod::getActivePeriod();
        $graduation_registration->load('documents');

        $eligibility = $this->syncService->checkEligibility($studentNumber);
        $campusData = $eligibility['data'] ?? [];

        return view('graduation_registrations.edit', [
            'registration' => $graduation_registration,
            'student' => $student,
            'documentTypes' => $documentTypes,
            'activePeriod' => $activePeriod,
            'eligibility' => $eligibility,
            'campusData' => $campusData,
        ]);
    }

    /**
     * Update a submitted/needs_review registration.
     */
    public function update(StoreGraduationRegistrationRequest $request, GraduationRegistration $graduation_registration)
    {
        if ((int) $graduation_registration->requirements_version === 2) {
            abort(409, 'Gunakan draft revisi agar berkas terverifikasi tetap terlindungi.');
        }

        abort_unless(app(GraduationDraftService::class)->isRegistrationOwner($request->user(), $graduation_registration->student_number),
            403, 'Anda tidak memiliki akses ke data ini.');

        return DB::transaction(function () use ($request, $graduation_registration) {
            $student = Student::where('student_number', $graduation_registration->student_number)->lockForUpdate()->firstOrFail();
            $registration = GraduationRegistration::whereKey($graduation_registration->id)->lockForUpdate()->firstOrFail();

            return $this->updateLegacy($request, $registration, $student);
        });
    }

    private function updateLegacy(StoreGraduationRegistrationRequest $request, GraduationRegistration $graduation_registration, Student $student)
    {
        $user = $request->user();
        if (! $graduation_registration->isEditable() || $graduation_registration->execution_result !== 'pending') {
            return redirect()->route('graduation-registrations.show', $graduation_registration)
                ->with('error', 'Pendaftaran ini tidak dapat diedit.');
        }

        app(GraduationDraftService::class)->ensureNotApproved($graduation_registration->student_number);
        $period = $graduation_registration->period()->lockForUpdate()->first();
        abort_unless($period?->isInStudentSemester() ?? ! AcademicPeriod::query()->exists(),
            409, GraduationPeriod::INACTIVE_SEMESTER_MESSAGE);
        abort_unless($period?->revisionIsOpen(), 422, 'Revisi belum dapat dikirim.');
        $isSubmit = $request->input('action') === 'submit';

        if ($isSubmit) {
            $blockers = app(GraduationAdmissionFacts::class)->forStudent($student)['blockers'];
            $currentChecks = array_intersect_key($blockers, array_flip(['graduation_payment', 'failed_courses']));
            if ($currentChecks !== []) {
                throw ValidationException::withMessages(array_combine(
                    array_map(fn ($field) => 'eligibility.'.$field, array_keys($currentChecks)),
                    array_values($currentChecks),
                ));
            }

            $eligibility = $this->syncService->checkEligibility($graduation_registration->student_number);
            if (! $eligibility['eligible']) {
                $reasonsText = implode(', ', $eligibility['reasons']);

                return redirect()->back()
                    ->withInput()
                    ->with('error', 'Pembaruan Pendaftaran Yudisium ditolak: Anda belum memenuhi syarat minimum yudisium ('.$reasonsText.').');
            }
        }

        $student->update([
            'phone_number' => $request->student_phone,
            'parent_phone_number' => $request->parent_phone,
        ]);

        $oldStatus = $graduation_registration->status;

        $honorsPredicate = $request->input('honors_predicate', 'none');
        $predicateCriteria = $honorsPredicate !== 'none' ? $request->input('predicate_criteria') : null;
        $umkmPartner = ($honorsPredicate !== 'none' && $predicateCriteria === 'hki') ? $request->input('predicate_umkm_partner') : null;
        $competitionLevel = ($honorsPredicate !== 'none' && $predicateCriteria === 'lomba') ? $request->input('predicate_competition_level') : null;
        $journalIndex = ($honorsPredicate !== 'none' && $predicateCriteria === 'publikasi') ? $request->input('predicate_journal_index') : null;

        $predicateDocumentPath = $graduation_registration->predicate_document_path;
        $predicateDocumentName = $graduation_registration->predicate_document_name;

        if ($request->hasFile('predicate_document') && $request->file('predicate_document')->isValid() && $honorsPredicate !== 'none') {
            $file = $request->file('predicate_document');
            $path = $file->store('graduation_documents', 'local');
            abort_unless($path, 500, 'Lampiran predikat gagal disimpan.');
            if ($predicateDocumentPath) {
                DB::afterCommit(fn () => GraduationRegistrationDocument::legacyDisk($predicateDocumentPath)->delete($predicateDocumentPath));
            }
            $predicateDocumentPath = $path;
            $predicateDocumentName = $file->getClientOriginalName();
        }

        $graduation_registration->update([
            'student_phone' => $request->student_phone,
            'parent_phone' => $request->parent_phone,
            'personal_email' => $request->personal_email,
            'has_title_change' => $request->has_title_change === 'ya' || $request->has_title_change === '1' || $request->has_title_change === true,
            'sk_update_status' => $request->has_title_change === 'ya' || $request->has_title_change === '1' ? $request->sk_update_status : null,
            'sk_update_submission_date' => $request->sk_update_status === 'not_processed_laa' ? $request->sk_update_submission_date : null,
            'revision_deadline' => $request->revision_deadline,
            'revision_completion_date' => $request->revision_completion_date,
            'biodata_correction_note' => $request->biodata_correction_note,
            'honors_predicate' => $honorsPredicate,
            'predicate_criteria' => $predicateCriteria,
            'predicate_umkm_partner' => $umkmPartner,
            'predicate_competition_level' => $competitionLevel,
            'predicate_journal_index' => $journalIndex,
            'predicate_document_path' => $predicateDocumentPath,
            'predicate_document_name' => $predicateDocumentName,
        ] + ($isSubmit ? [
            'status' => GraduationRegistration::STATUS_SUBMITTED,
            'submitted_by' => $user->id,
            'submitted_at' => $graduation_registration->submitted_at ?? now(),
            'review_notes' => null,
        ] : []));

        try {
            $this->syncService->syncRegistrationData($graduation_registration, $user->id);
        } catch (CampusDataGrabException $e) {
            session()->flash('warning', 'Pendaftaran diperbarui, namun data akademik hasil impor belum dapat disinkronkan: '.$e->getMessage());
        }

        // Handle document uploads
        $this->handleDocumentUploads($graduation_registration, $request);

        // Log the action
        $action = $isSubmit
            ? ($oldStatus === GraduationRegistration::STATUS_NEEDS_REVIEW ? 'resubmitted' : 'submitted')
            : 'updated';

        $graduation_registration->logAction(
            $action,
            $oldStatus,
            $graduation_registration->status,
            null,
            $user->id
        );

        $message = $isSubmit
            ? 'Pendaftaran yudisium berhasil diajukan.'
            : 'Draft pendaftaran yudisium berhasil diperbarui.';

        return redirect()->route('graduation-registrations.show', $graduation_registration)
            ->with('success', $message);
    }

    //  ADMIN / STAFF-FACING ACTIONS

    /**
     * List all submissions with filters (admin/staff view).
     */
    public function adminIndex(Request $request)
    {
        return app(GraduationReviewController::class)->index($request);
    }

    /**
     * Show a single submission detail (admin/staff view).
     */
    public function adminShow(Request $request, GraduationRegistration $graduation_registration)
    {
        if ((int) $graduation_registration->requirements_version === 2) {
            return app(GraduationReviewController::class)->show($request, $graduation_registration);
        }

        app(GraduationProgramAccess::class)->authorize($request->user(), $graduation_registration);
        $graduation_registration->load(['documents', 'submitter', 'reviewer.roles', 'logs' => fn ($logs) => $logs->registrationReview()->with('performer.roles')]);
        $documentTypes = GraduationRegistration::DOCUMENT_TYPES;
        $maskAdminActor = ! $request->user()->can(['graduation_registration_review', 'edit-graduation-payment']);

        return view('admin.graduation_registrations.show', [
            'registration' => $graduation_registration,
            'documentTypes' => $documentTypes,
            'maskAdminActor' => $maskAdminActor,
        ]);
    }

    /**
     * Process a review action (approve, reject, or request revision).
     */
    public function review(ReviewGraduationRegistrationRequest $request, GraduationRegistration $graduation_registration)
    {
        abort_unless($request->user()->can('edit-graduation-payment'), 403);
        if ((int) $graduation_registration->requirements_version === 2) {
            return app(GraduationReviewController::class)->review($request, $graduation_registration);
        }

        return DB::transaction(function () use ($request, $graduation_registration) {
            Student::where('student_number', $graduation_registration->student_number)->lockForUpdate()->first();
            $registration = GraduationRegistration::whereKey($graduation_registration->id)->lockForUpdate()->firstOrFail();

            return $this->reviewLegacy($request, $registration);
        });
    }

    private function reviewLegacy(ReviewGraduationRegistrationRequest $request, GraduationRegistration $graduation_registration)
    {
        if (! $graduation_registration->isReviewable() || $graduation_registration->execution_result !== 'pending') {
            return redirect()->route('admin.graduation-registrations.show', $graduation_registration)
                ->with('error', 'Status pengajuan ini tidak dapat diubah.');
        }

        $user = auth()->user();
        $oldStatus = $graduation_registration->status;

        $inputStatus = $request->input('status') ?: $request->input('action');

        $newStatus = match ($inputStatus) {
            'approve', 'approved' => GraduationRegistration::STATUS_APPROVED,
            'reject', 'rejected' => GraduationRegistration::STATUS_REJECTED,
            'needs_review', 'revisi' => GraduationRegistration::STATUS_NEEDS_REVIEW,
            default => GraduationRegistration::STATUS_APPROVED,
        };

        $freeOfSanction = $request->boolean('is_free_of_sanction');
        $cumlaudeVerified = $request->boolean('cumlaude_verified_by_admin');
        if ($newStatus === GraduationRegistration::STATUS_APPROVED) {
            app(GraduationDraftService::class)->ensureNotApproved($graduation_registration->student_number);
        }
        if ($newStatus === GraduationRegistration::STATUS_APPROVED
            && $graduation_registration->documents()->where('status', '!=', 'verified')->exists()) {
            return back()->withInput()->with('error', 'Semua dokumen yang telah diunggah harus berstatus sesuai/terverifikasi sebelum pendaftaran dapat disetujui.');
        }

        if ($newStatus === GraduationRegistration::STATUS_APPROVED
            && (! $freeOfSanction || (($graduation_registration->honors_predicate ?? 'none') !== 'none' && ! $cumlaudeVerified))) {
            return back()->withInput()->with('error', 'Checklist sanksi dan verifikasi predikat wajib diselesaikan sebelum menyetujui pendaftaran.');
        }

        $actionLabel = match ($newStatus) {
            GraduationRegistration::STATUS_APPROVED => 'approved',
            GraduationRegistration::STATUS_REJECTED => 'rejected',
            GraduationRegistration::STATUS_NEEDS_REVIEW => 'revision_requested',
            default => 'updated',
        };

        $graduation_registration->update([
            'status' => $newStatus,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'review_notes' => $request->review_notes,
            'is_free_of_sanction' => $freeOfSanction,
            'cumlaude_verified_by_admin' => $cumlaudeVerified,
        ]);

        $graduation_registration->logAction(
            $actionLabel,
            $oldStatus,
            $newStatus,
            $request->review_notes,
            $user->id
        );

        $messages = [
            GraduationRegistration::STATUS_APPROVED => 'Pendaftaran yudisium berhasil disetujui.',
            GraduationRegistration::STATUS_REJECTED => 'Pendaftaran yudisium berhasil ditolak.',
            GraduationRegistration::STATUS_NEEDS_REVIEW => 'Permintaan revisi berhasil dikirim ke mahasiswa.',
        ];

        return redirect()->route('admin.graduation-registrations.show', $graduation_registration)
            ->with('success', $messages[$newStatus] ?? 'Status pendaftaran yudisium berhasil diperbarui.');
    }

    // PRIVATE HELPERS
    /**
     * Handle uploading documents from the request.
     */
    private function handleDocumentUploads(GraduationRegistration $registration, Request $request): void
    {
        if (! $request->hasFile('documents')) {
            return;
        }

        foreach (array_intersect_key($request->file('documents'), GraduationRegistration::DOCUMENT_TYPES) as $type => $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }

            $path = $file->store('graduation_documents', 'local');
            abort_unless($path, 500, 'Dokumen Yudisium gagal disimpan.');
            $existing = $registration->documents()->where('document_type', $type)->first();
            if ($existing) {
                DB::afterCommit(fn () => $existing->fileDisk()->delete($existing->file_path));
                $existing->delete();
            }

            $registration->documents()->create([
                'document_type' => $type,
                'file_name' => $file->getClientOriginalName(),
                'file_path' => $path,
                'file_size' => $file->getSize(),
                'file_type' => $file->extension(),
                'storage_disk' => 'local',
                'status' => 'pending',
                'uploaded_at' => now(),
            ]);
        }
    }

    /**
     * Delete a graduation registration submission (admin action).
     */
    public function adminDestroy(GraduationRegistration $graduation_registration)
    {
        abort_unless(auth()->user()->can(['graduation_registration_review', 'graduation_registration_delete', 'edit-graduation-payment']), 403);
        abort_if($graduation_registration->execution_version > 0, 409, 'Pengajuan sudah memiliki riwayat pelaksanaan Yudisium dan tidak dapat dihapus.');
        if ((int) $graduation_registration->requirements_version === 2) {
            app(GraduationApplicationDeletion::class)->delete(auth()->user(), $graduation_registration);

            return back()->with('success', 'Data pengajuan yudisium berhasil dihapus.');
        }

        // Delete associated files from storage
        foreach ($graduation_registration->documents as $doc) {
            $doc->fileDisk()->delete($doc->file_path);
            $doc->delete();
        }

        $predicatePath = $graduation_registration->predicate_document_path;
        $graduation_registration->delete();
        if ($predicatePath) {
            GraduationRegistrationDocument::legacyDisk($predicatePath)->delete($predicatePath);
        }

        return back()->with('success', 'Data pengajuan pendaftaran yudisium berhasil dihapus.');
    }

    /**
     * Sync data dari sistem kampus secara manual (AJAX endpoint).
     */
    public function syncCampusData(GraduationRegistration $graduation_registration)
    {
        $user = auth()->user();
        $canReview = $user->can(['graduation_registration_review', 'edit-graduation-payment']);
        if (! $canReview
            && ! app(GraduationDraftService::class)->isRegistrationOwner($user, $graduation_registration->student_number)) {
            return response()->json(['success' => false, 'message' => 'Anda tidak memiliki akses ke pengajuan ini.'], 403);
        }

        if ((int) $graduation_registration->requirements_version === 2) {
            return back()->with('info', 'Data pengiriman tersimpan sebagai snapshot. Sinkronisasi akademik berlaku untuk pengajuan berikutnya.');
        }

        try {
            $graduation_registration = DB::transaction(function () use ($graduation_registration, $user, $canReview) {
                Student::where('student_number', $graduation_registration->student_number)->lockForUpdate()->first();
                $registration = GraduationRegistration::whereKey($graduation_registration->id)->lockForUpdate()->firstOrFail();
                abort_unless($registration->execution_result === 'pending', 409, 'Hasil pelaksanaan Yudisium sudah ditetapkan.');
                if (! $canReview) {
                    app(GraduationDraftService::class)->ensureNotApproved($registration->student_number);
                    $period = $registration->period()->lockForUpdate()->first();
                    abort_unless($registration->isEditable() && $period?->isInStudentSemester()
                        && $period->revisionIsOpen(), 422, 'Revisi belum dapat dilakukan.');
                }

                $this->syncService->syncRegistrationData($registration, $user->id);

                return $registration;
            });

            return response()->json([
                'success' => true,
                'message' => 'Data berhasil disinkronkan dari sistem kampus',
                'data' => [
                    'last_synced_at' => $graduation_registration->last_synced_at?->format('d/m/Y H:i'),
                    'student_name' => $graduation_registration->student_name,
                    'tak_score' => $graduation_registration->tak_score,
                    'eprt_score' => $graduation_registration->eprt_score,
                    'exam_date' => $graduation_registration->exam_date?->format('d/m/Y'),
                    'level_3_exam_status' => $graduation_registration->level_3_exam_status_label,
                    'ibasila_photo_approval_status' => $graduation_registration->ibasila_photo_approval_status_label,
                ],
            ]);
        } catch (CampusDataGrabException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'error_code' => $e->getCampusErrorCode(),
            ], 422);
        }
    }

    /**
     * Export data bahan sidang yudisium ke format Excel (.xlsx).
     */
    public function exportExcel(Request $request)
    {
        return app(GraduationReviewController::class)->export($request);
    }
}
