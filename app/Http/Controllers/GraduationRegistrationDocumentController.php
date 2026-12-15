<?php

namespace App\Http\Controllers;

use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDocument;
use App\Models\SidangTaRegistrationDocument;
use App\Models\Student;
use App\Models\User;
use App\Notifications\DocumentRevisionNotification;
use App\Services\GraduationAdmissionFacts;
use App\Services\GraduationDraftService;
use App\Services\GraduationProgramAccess;
use App\Services\GraduationReviewService;
use App\Support\SidangTaMeetRequirements;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class GraduationRegistrationDocumentController extends Controller
{
    private const PRIVATE_DOCUMENT_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'X-Content-Type-Options' => 'nosniff',
    ];

    public function taBiodata(Request $request, SidangTaRegistrationDocument $document)
    {
        $user = $request->user();
        abort_unless($user->can('graduation_registration_read')
            && app(GraduationDraftService::class)->isRegistrationOwner($user, $document->registration->student_number), 403);

        return $this->previewTaBiodata($document);
    }

    public function taBiodataForRegistration(Request $request, GraduationRegistration $registration, SidangTaRegistrationDocument $document)
    {
        $this->authorizeRead($request->user(), $registration);
        abort_unless($registration->student_number === $document->registration->student_number, 403);

        return $this->previewTaBiodata($document);
    }

    private function previewTaBiodata(SidangTaRegistrationDocument $document)
    {
        abort_unless(in_array($document->document_type, SidangTaMeetRequirements::DIPLOMA, true)
            && $document->registration->status === 'approved', 404);
        $number = $document->registration->student_number;
        $evidence = app(GraduationAdmissionFacts::class)->taBiodata($number);
        abort_unless(($evidence[$document->document_type]['public_id'] ?? null) === $document->public_id, 404);

        return $this->previewTaPdf($document);
    }

    public function taWaiver(Request $request, SidangTaRegistrationDocument $document)
    {
        abort_unless($document->document_type === SidangTaMeetRequirements::WAIVER, 404);
        $number = $document->registration->student_number;
        $user = $request->user();
        $canReview = $user->can(['graduation_registration_review', 'edit-graduation-payment']);
        if ($canReview || $user->can(GraduationProgramAccess::PERMISSION)) {
            $references = GraduationRegistration::where('student_number', $number)
                ->where('academic_snapshot->ta_waiver->public_id', $document->public_id);
            if (! $canReview) {
                $access = app(GraduationProgramAccess::class);
                $program = $access->programFor($user);
                abort_if($program === null, 403);
                $access->scope($references, $program);
            }
            abort_unless($references->exists(), 403);
        } else {
            abort_unless($user->can('graduation_registration_read')
                && app(GraduationDraftService::class)->isRegistrationOwner($user, $number), 403);
        }

        return $this->previewTaPdf($document);
    }

    private function previewTaPdf(SidangTaRegistrationDocument $document)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->file_path), 404);

        return $disk->response($document->file_path, $document->file_name, [
            'Content-Type' => 'application/pdf',
        ] + self::PRIVATE_DOCUMENT_HEADERS);
    }

    /**
     * Download a graduation registration document.
     */
    public function download(GraduationRegistrationDocument $document)
    {
        $this->authorizeRead(auth()->user(), $document->registration);
        return $this->serve($document->fileDisk(), $document->file_path, $document->file_name, true);
    }

    public function preview(GraduationRegistrationDocument $document)
    {
        $this->authorizeRead(auth()->user(), $document->registration);

        return $this->serve($document->fileDisk(), $document->file_path, $document->file_name);
    }

    public function predicatePreview(GraduationRegistration $registration)
    {
        return $this->servePredicate($registration, false);
    }

    public function predicateDownload(GraduationRegistration $registration)
    {
        return $this->servePredicate($registration, true);
    }

    private function servePredicate(GraduationRegistration $registration, bool $download)
    {
        $user = auth()->user();
        abort_unless($user->can(['graduation_registration_review', 'edit-graduation-payment'])
            || app(GraduationDraftService::class)->isRegistrationOwner($user, $registration->student_number), 403);

        $path = $registration->predicate_document_path;
        abort_unless(filled($path), 404, 'Berkas tidak ditemukan.');

        return $this->serve(GraduationRegistrationDocument::legacyDisk($path), $path,
            $registration->predicate_document_name ?: 'Lampiran predikat', $download);
    }

    private function serve(FilesystemAdapter $disk, string $path, string $name, bool $download = false)
    {
        abort_unless($disk->exists($path), 404, 'Berkas tidak ditemukan.');
        $mime = $disk->mimeType($path);

        if (! in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            $mime = 'application/octet-stream';
            $download = true;
        }
        $headers = ['Content-Type' => $mime] + self::PRIVATE_DOCUMENT_HEADERS;

        return $download ? $disk->download($path, $name, $headers) : $disk->response($path, $name, $headers);
    }

    private function authorizeRead(User $user, GraduationRegistration $registration): void
    {
        if ($user->can(['graduation_registration_review', 'edit-graduation-payment'])) {
            return;
        }

        if ($user->can(GraduationProgramAccess::PERMISSION)) {
            app(GraduationProgramAccess::class)->authorize($user, $registration);

            return;
        }

        abort_unless(app(GraduationDraftService::class)->isRegistrationOwner($user, $registration->student_number),
            403, 'Anda tidak memiliki akses ke dokumen ini.');
    }

    /**
     * Delete a graduation registration document (only for editable registrations).
     */
    public function destroy(GraduationRegistrationDocument $document)
    {
        $user = auth()->user();
        $registration = $document->registration;
        $canReview = $user->can(['graduation_registration_review', 'edit-graduation-payment']);
        abort_unless($canReview
            || app(GraduationDraftService::class)->isRegistrationOwner($user, $registration->student_number),
            403, 'Anda tidak memiliki akses ke dokumen ini.');
        return DB::transaction(function () use ($registration, $document, $canReview) {
            Student::where('student_number', $registration->student_number)->lockForUpdate()->first();
            $registration = GraduationRegistration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
            $document = $registration->documents()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            abort_if((int) $registration->requirements_version === 2, 409, 'Perbaiki dokumen melalui draft revisi.');

            if (! $registration->isEditable() || $registration->execution_result !== 'pending') {
                return back()->with('error', 'Dokumen tidak dapat dihapus.');
            }

            if (! $canReview) {
                app(GraduationDraftService::class)->ensureNotApproved($registration->student_number);
                $period = $registration->period()->lockForUpdate()->first();
                abort_unless($period?->isInStudentSemester() && $period->revisionIsOpen(), 422, 'Revisi belum dapat dilakukan.');
            }

            $disk = $document->fileDisk();
            $path = $document->file_path;
            $document->delete();
            DB::afterCommit(function () use ($disk, $path) {
                if (! GraduationRegistrationDocument::where('file_path', $path)->exists()) {
                    $disk->delete($path);
                }
            });

            return back()->with('success', 'Dokumen berhasil dihapus.');
        }, 3);
    }

    /**
     * Review a graduation registration document (setuju/tolak).
     */
    public function review(Request $request, GraduationRegistrationDocument $document)
    {
        $registration = $document->registration;
        abort_if(! $registration, 404, 'Dokumen tidak ditemukan.');
        $returnUrl = route('admin.graduation-registrations.show', $registration).'#review-document-'.$document->getRouteKey();

        if ((int) $registration->requirements_version === 2) {
            try {
                $registration = app(GraduationReviewService::class)->markDocument($request->user(), $document, $request->all());
            } catch (ValidationException $exception) {
                if (! $request->expectsJson()) {
                    $exception->redirectTo($returnUrl);
                }

                throw $exception;
            } catch (HttpExceptionInterface $exception) {
                if ($request->expectsJson() || $exception->getStatusCode() !== 409) {
                    throw $exception;
                }

                return redirect()->to($returnUrl)->withErrors(['version' => $exception->getMessage()]);
            }
            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'data' => $registration]);
            }

            return redirect()->to($returnUrl)->with('success', 'Penilaian dokumen disimpan.');
        }

        abort_unless($request->user()->can(['graduation_registration_review', 'edit-graduation-payment']), 403);

        // Validasi input
        $validator = Validator::make($request->all(), [
            'status' => ['required', 'string', 'in:verified,rejected'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'status.required' => 'Status review wajib diisi.',
            'status.in' => 'Status review tidak valid.',
        ]);

        if ($validator->fails()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi gagal.',
                    'errors' => $validator->errors(),
                ], 422);
            }

            return redirect()->to($returnUrl)->withErrors($validator)->withInput();
        }

        // Update the file status and make a submitted application editable when a revision is requested.
        $previousStatus = $document->getOriginal('status');
        $previousNotes = $document->getOriginal('notes');
        $newStatus = $request->input('status');

        DB::transaction(function () use ($document, $registration, $newStatus, $request) {
            Student::where('student_number', $registration->student_number)->lockForUpdate()->first();
            $registration = GraduationRegistration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
            abort_unless($registration->execution_result === 'pending', 409, 'Hasil pelaksanaan Yudisium sudah ditetapkan.');
            $document->update([
                'status' => $newStatus,
                'notes' => $request->input('notes'),
            ]);

            if ($newStatus === 'rejected' && $registration->isReviewable()) {
                $oldRegistrationStatus = $registration->status;
                if ($oldRegistrationStatus === GraduationRegistration::STATUS_SUBMITTED) {
                    $registration->update(['status' => GraduationRegistration::STATUS_NEEDS_REVIEW]);
                }

                $registration->logAction(
                    'document_revision_requested',
                    $oldRegistrationStatus,
                    $registration->fresh()->status,
                    $document->getDocumentTypeLabelAttribute()
                        .($document->notes ? ': '.$document->notes : ''),
                    auth()->id()
                );
            }
        });

        // Send revision notification only when document is rejected
        if ($newStatus === 'rejected') {
            $this->sendRevisionNotification($document, $previousStatus, $previousNotes);
        }

        // Return response
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Review dokumen berhasil disimpan.',
                'data' => [
                    'status' => $document->status,
                    'status_label' => $document->getStatusLabelAttribute(),
                    'status_badge' => $document->getStatusBadgeAttribute(),
                    'notes' => $document->notes,
                    'registration_status' => $registration->fresh()->status,
                ],
            ]);
        }

        return redirect()->to($returnUrl)->with('success', 'Review dokumen berhasil disimpan.');
    }

    /**
     * Send database notification to the student when their document needs revision.
     *
     * Notification is only sent when:
     * - status is rejected
     * - previous status was not rejected, OR
     * - notes have changed while remaining rejected
     *
     * If the student user cannot be found, the review still succeeds
     * and a warning is logged � no exception is thrown.
     */
    private function sendRevisionNotification(
        GraduationRegistrationDocument $document,
        ?string $previousStatus,
        ?string $previousNotes
    ): void {
        // Skip duplicate notification if status and revision note did not change.
        if ($previousStatus === 'rejected' && $previousNotes === $document->notes) {
            return;
        }

        $registration = $document->registration;
        if (! $registration) {
            Log::warning('DocumentRevisionNotification: registration not found', [
                'document_id' => $document->id,
            ]);

            return;
        }

        $studentNumber = $registration->student_number;
        $student = Student::where('student_number', $studentNumber)->first();

        if (! $student) {
            Log::warning('DocumentRevisionNotification: student not found', [
                'registration_id' => $registration->id,
                'student_number' => $studentNumber,
                'document_id' => $document->id,
            ]);

            return;
        }

        // Resolve User from Student using the existing project pattern:
        // employee_id (NIM) ? username ? email
        $user = User::where('employee_id', $student->student_number)->first();

        if (! $user) {
            $user = User::where('username', $student->student_number)->first();
        }

        if (! $user && $student->email) {
            $user = User::where('email', $student->email)->first();
        }

        if (! $user) {
            Log::warning('DocumentRevisionNotification: user not found for student', [
                'student_number' => $student->student_number,
                'student_email' => $student->email,
                'registration_id' => $registration->id,
                'document_id' => $document->id,
            ]);

            return;
        }

        $user->notify(new DocumentRevisionNotification($document));
    }
}
