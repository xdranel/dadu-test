<?php

namespace App\Http\Controllers;

use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDraft;
use App\Models\GraduationRegistrationDraftDocument;
use App\Services\GraduationDraftService;
use App\Services\GraduationFormGuideService;
use App\Support\GraduationFormGuideSlots;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class GraduationDraftController extends Controller
{
    public function __construct(private GraduationDraftService $drafts) {}

    private function data(Request $request, ?GraduationRegistrationDraft $draft = null): array
    {
        $student = $draft ? $this->drafts->owned($request->user(), $draft) : $this->drafts->studentFor($request->user());
        $admission = $this->drafts->admissionForDraft($student, $draft);
        $taWaiver = $admission['ta_waiver'];

        return compact('student', 'admission', 'draft', 'taWaiver');
    }

    private function response(Request $request, GraduationRegistrationDraft $draft, int $status = 200, ?string $route = null)
    {
        if ($request->expectsJson()) {
            return response()->json(['data' => $draft->fresh()->load('documents')], $status);
        }

        return redirect($route ?? route('graduation-drafts.edit', $draft));
    }

    public function index(Request $request)
    {
        $nim = $this->drafts->studentFor($request->user())->student_number;
        $data['periods'] = GraduationPeriod::visibleToStudents()->orderBy('open_at')->get();
        $data['openPeriods'] = $this->drafts->availablePeriods($nim, GraduationPeriod::openForRegistration()->get());
        $data['activeDraft'] = GraduationRegistrationDraft::where('owner_user_id', $request->user()->id)->where('status', 'active')->latest()->first();
        $data['registrations'] = GraduationRegistration::forStudent($nim)->with('period')->latest()->paginate(10);
        $data['activeRegistration'] = GraduationRegistration::forStudent($nim)->with('period')->whereIn('status', ['submitted', 'needs_review'])->where('execution_result', '!=', 'failed')->latest()->first();
        $data['approvedRegistration'] = $this->drafts->approvedRegistration($nim);

        return view('graduation_registrations.modern-index', $data);
    }

    public function create(Request $request)
    {
        $data = $this->data($request);
        $nim = $data['student']->student_number;
        if ($approved = $this->drafts->approvedRegistration($nim)) {
            return redirect()->route('graduation-registrations.show', $approved);
        }
        $active = GraduationRegistration::forStudent($nim)->whereIn('status', ['submitted', 'needs_review'])->where('execution_result', '!=', 'failed')->latest()->first();
        if ($active) {
            return redirect()->route($active->status === 'needs_review' ? 'graduation-registrations.edit' : 'graduation-registrations.show', $active);
        }
        $draft = GraduationRegistrationDraft::where('owner_user_id', $request->user()->id)->where('status', 'active')->whereNull('source_registration_id')->first();
        if ($draft) {
            if (! $draft->period?->isInStudentSemester()) {
                return to_route('graduation-registrations.index')->withErrors(['draft' => GraduationPeriod::INACTIVE_SEMESTER_MESSAGE]);
            }

            return redirect()->route('graduation-drafts.edit', $draft);
        }
        $data['periods'] = $this->drafts->availablePeriods($nim, GraduationPeriod::openForRegistration()->get());

        return view('graduation_registrations.modern-start', $data);
    }

    public function store(Request $request)
    {
        $request->validate(['graduation_period_id' => 'required|integer|exists:graduation_periods,id']);

        return $this->response($request, $this->drafts->start($request->user(), $request->all()), 201);
    }

    public function startRevision(Request $request, GraduationRegistration $registration)
    {
        return $this->response($request, $this->drafts->startRevision($request->user(), $registration), 201);
    }

    public function edit(Request $request, GraduationRegistrationDraft $draft)
    {
        $data = $this->data($request, $draft);
        abort_unless($draft->status === 'active', 409);
        if ($approved = $this->drafts->approvedRegistration($draft->student_number)) {
            return redirect()->route('graduation-registrations.show', $approved);
        }
        if (! $draft->period?->isInStudentSemester()) {
            return to_route('graduation-registrations.index')->withErrors(['draft' => GraduationPeriod::INACTIVE_SEMESTER_MESSAGE]);
        }
        if ($draft->sourceRegistration && ! $draft->period->revisionIsOpen()) {
            return to_route('graduation-registrations.show', $draft->sourceRegistration);
        }
        $step = max(1, min(3, (int) $request->query('step', 1)));
        $draft->load('documents', 'period', 'sourceRegistration.documents');
        $firstIncomplete = $this->drafts->firstIncomplete($draft, $data['admission']);
        $maxStep = $firstIncomplete ?? 3;
        if ($step > $maxStep) {
            return redirect()->route('graduation-drafts.edit', [$draft, 'step' => $maxStep]);
        }

        $data += ['step' => $step, 'maxStep' => $maxStep, 'reviewReady' => $firstIncomplete === null,
            'payload' => $draft->payload ?? [], 'editableTypes' => $this->drafts->editableTypes($draft, $data['admission']),
            'mutableFields' => $this->drafts->mutableFields($draft), 'formGuides' => app(GraduationFormGuideService::class)->activeForSlots(array_keys(GraduationFormGuideSlots::labels()))];

        return view('graduation_registrations.modern-wizard', $data);
    }

    public function saveStep(Request $request, GraduationRegistrationDraft $draft, int $step)
    {
        abort_unless(in_array($step, [1, 2, 3], true), 404);
        $request->validate(['version' => 'required|integer|min:0', 'documents' => 'sometimes|array']);
        $draft = $this->drafts->save($request->user(), $draft, $step, (int) $request->input('version'), $request->all(), $request->file('documents', []));
        $next = $request->input('next') ? min(3, $step + 1) : $step;

        return $this->response($request, $draft, 200, route('graduation-drafts.edit', [$draft, 'step' => $next]));
    }

    public function prepareReview(Request $request, GraduationRegistrationDraft $draft)
    {
        $request->validate(['version' => 'required|integer|min:0']);
        $draft = $this->drafts->review($request->user(), $draft, (int) $request->input('version'));

        return $this->response($request, $draft, 200, route('graduation-drafts.review', $draft));
    }

    public function reviewPage(Request $request, GraduationRegistrationDraft $draft)
    {
        $data = $this->data($request, $draft);
        abort_unless($draft->status === 'active' && $draft->reviewed_version === $draft->version, 409, 'Tinjau ulang draft terbaru.');
        if ($approved = $this->drafts->approvedRegistration($draft->student_number)) {
            return redirect()->route('graduation-registrations.show', $approved);
        }
        if (! $draft->period?->isInStudentSemester()) {
            return to_route('graduation-registrations.index')->withErrors(['draft' => GraduationPeriod::INACTIVE_SEMESTER_MESSAGE]);
        }
        if ($draft->sourceRegistration && ! $draft->period->revisionIsOpen()) {
            return to_route('graduation-registrations.show', $draft->sourceRegistration);
        }
        $draft->load('documents', 'period');
        $data['payload'] = $draft->payload ?? [];
        $data['formGuides'] = app(GraduationFormGuideService::class)->activeForSlots(['review']);

        return view('graduation_registrations.modern-review', $data);
    }

    public function submit(Request $request, GraduationRegistrationDraft $draft)
    {
        $request->validate(['version' => 'required|integer|min:0', 'declaration_accepted' => 'required|accepted']);
        $registration = $this->drafts->submit($request->user(), $draft, (int) $request->input('version'), $request->boolean('declaration_accepted'));
        if ($request->expectsJson()) {
            return response()->json(['data' => $registration]);
        }

        return redirect()->route('graduation-registrations.show', $registration)->with('success', 'Pengajuan yudisium berhasil dikirim.');
    }

    public function destroy(Request $request, GraduationRegistrationDraft $draft)
    {
        $request->validate(['version' => 'required|integer|min:0']);
        $this->drafts->destroy($request->user(), $draft, (int) $request->input('version'));
        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('graduation-registrations.index')->with('success', 'Draft dihapus.');
    }

    public function receipt(Request $request, GraduationRegistration $registration)
    {
        $student = $this->drafts->studentFor($request->user());
        abort_unless($student->student_number === $registration->student_number, 403);
        $registration->load('documents', 'period');

        $canRevise = $registration->status === 'needs_review' && $registration->execution_result !== 'failed'
            && $request->user()->can('graduation_registration_update')
            && $registration->period?->isInStudentSemester()
            && $registration->period->revisionIsOpen()
            && $this->drafts->approvedRegistration($student->student_number) === null;

        return view('graduation_registrations.modern-receipt', compact('registration', 'student', 'canRevise'));
    }

    public function revisionPage(Request $request, GraduationRegistration $registration)
    {
        $student = $this->drafts->studentFor($request->user());
        abort_unless($student->student_number === $registration->student_number, 403);
        if ($approved = $this->drafts->approvedRegistration($student->student_number)) {
            return redirect()->route('graduation-registrations.show', $approved);
        }
        abort_unless($registration->status === 'needs_review' && $registration->execution_result !== 'failed', 409);
        if (! $registration->period?->isInStudentSemester()) {
            return to_route('graduation-registrations.show', $registration)->withErrors(['draft' => GraduationPeriod::INACTIVE_SEMESTER_MESSAGE]);
        }
        if (! $registration->period?->revisionIsOpen()) {
            return to_route('graduation-registrations.show', $registration);
        }
        $registration->load('documents', 'period');
        $revisionDraft = GraduationRegistrationDraft::where('source_registration_id', $registration->id)->where('owner_user_id', $request->user()->id)->where('status', 'active')->first();

        return view('graduation_registrations.modern-revision', compact('registration', 'student', 'revisionDraft'));
    }

    private function media(Request $request, GraduationRegistrationDraftDocument $document, bool $download)
    {
        $this->drafts->owned($request->user(), $document->draft);
        abort_unless($document->draft->status === 'active', 404);
        $disk = Storage::disk($document->storage_disk ?: 'local');
        abort_unless($disk->exists($document->file_path), 404);

        $mime = $disk->mimeType($document->file_path);
        if (! in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            $mime = 'application/octet-stream';
            $download = true;
        }
        $headers = ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        return $download
            ? $disk->download($document->file_path, $document->file_name, $headers)
            : $disk->response($document->file_path, $document->file_name, $headers);
    }

    public function preview(Request $request, GraduationRegistrationDraftDocument $document)
    {
        return $this->media($request,$document,false);
    }

    public function download(Request $request, GraduationRegistrationDraftDocument $document)
    {
        return $this->media($request,$document,true);
    }
}
