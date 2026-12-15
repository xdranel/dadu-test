<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Services\GraduationAdmissionFacts;
use App\Services\GraduationProgramAccess;
use App\Services\GraduationReviewExport;
use App\Services\GraduationReviewQuery;
use App\Services\GraduationReviewService;
use App\Support\GraduationRequirements;
use App\Support\ReviewSemesterFilter;
use App\Support\ReviewPagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GraduationReviewController extends Controller
{
    public function __construct(private GraduationReviewQuery $queries, private GraduationReviewService $reviews,
        private GraduationReviewExport $exports, private GraduationProgramAccess $programAccess) {}

    private function authorizeReviewer(Request $request): void
    {
        abort_unless($request->user()?->can(['graduation_registration_review', 'edit-graduation-payment']), 403);
    }

    public function index(Request $request)
    {
        $canReview = $request->user()->can(['graduation_registration_review', 'edit-graduation-payment']);
        $program = $canReview ? null : $this->programAccess->programFor($request->user());
        abort_if(! $canReview && $program === null, 403);

        $filters = $this->queries->filters($request, $canReview);
        $hasUserFilters = $filters !== [];
        if ($canReview) {
            $filters = ReviewSemesterFilter::resolve($filters);
        }
        $registrations = ReviewPagination::paginate(
            $this->queries->query($filters, $program)->with(['period', 'documents'])->orderByDesc('id'), $request, $filters);
        $includeLegacy = $canReview && in_array($filters['academic_period'], ['all', 'unlinked'], true);
        $periodQuery = GraduationPeriod::orderByDesc('id');
        if (! $canReview) {
            ReviewSemesterFilter::onlyCurrentSemester($periodQuery);
        }

        return view('admin.graduation_registrations.modern-index', [
            'registrations' => $registrations, 'filters' => $filters, 'counts' => $this->queries->counts($filters, $program),
            'statuses' => GraduationReviewQuery::STATUSES, 'criteria' => GraduationRequirements::criteriaLabels(),
            'canReview' => $canReview, 'hasUserFilters' => $hasUserFilters,
            'periods' => ReviewSemesterFilter::periods($periodQuery->get(), $filters),
            'currentAcademicPeriod' => AcademicPeriod::current(),
            'legacyPeriods' => $includeLegacy
                ? GraduationRegistration::whereNull('graduation_period_id')->distinct()->orderBy('graduation_period')->pluck('graduation_period')
                : collect(),
            'studyPrograms' => $canReview
                ? GraduationRegistration::whereNotNull('study_program')->distinct()->orderBy('study_program')->pluck('study_program')
                : collect(),
        ]);
    }

    public function show(Request $request, GraduationRegistration $graduationRegistration)
    {
        $this->programAccess->authorize($request->user(), $graduationRegistration);
        $canReview = $request->user()->can(['graduation_registration_review', 'edit-graduation-payment']);
        $reviewable = $canReview && $this->reviews->canReviewStatus($graduationRegistration);
        $graduationRegistration->load(['documents', 'period']);

        return view('admin.graduation_registrations.modern-show', ['registration' => $graduationRegistration,
            'payload' => $graduationRegistration->submitted_payload ?? [],
            'admission' => $graduationRegistration->academic_snapshot ?? [],
            'taBiodata' => app(GraduationAdmissionFacts::class)->taBiodata($graduationRegistration->student_number),
            'canReview' => $canReview,
            'revisionBlockers' => $reviewable ? $this->reviews->revisionBlockers($graduationRegistration) : [],
            'approvalBlockers' => $reviewable ? $this->reviews->approvalBlockers($graduationRegistration) : [],
            'reviewable' => $reviewable,
            'documentTypes' => GraduationRequirements::documentTypes($graduationRegistration->submitted_payload ?? [], $graduationRegistration->academic_snapshot ?? [])]);
    }

    public function review(Request $request, GraduationRegistration $graduationRegistration)
    {
        $this->authorizeReviewer($request);
        $registration = $this->reviews->decide($request->user(), $graduationRegistration, $request->all());
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'status' => $registration->status, 'version' => $registration->lock_version]);
        }

        return redirect()->route('admin.graduation-registrations.show', $registration)->with('success', 'Keputusan pengajuan disimpan.');
    }

    public function updateListStatus(Request $request)
    {
        $this->authorizeReviewer($request);
        $data = $request->validate([
            'registrations' => 'required|array|list|min:1|max:'.ReviewPagination::BULK_LIMIT,
            'registrations.*' => 'required|integer|min:1|distinct',
            'versions' => 'required|array|max:'.ReviewPagination::BULK_LIMIT,
            'versions.*' => 'required|integer|min:0',
            'status' => 'required|in:needs_review,rejected,submitted',
            'review_notes' => 'required_if:status,needs_review,rejected|nullable|string|max:2000',
        ], ['review_notes.required_if' => 'Isi alasan revisi atau penolakan.']);
        DB::transaction(function () use ($request, $data) {
            $registrations = GraduationRegistration::whereKey($data['registrations'])->orderBy('id')->get();
            abort_unless($registrations->count() === count($data['registrations']), 409, 'Daftar pengajuan berubah. Muat ulang halaman.');
            foreach ($registrations as $registration) {
                $version = $data['versions'][$registration->id] ?? null;
                abort_if($version === null, 409, 'Versi pengajuan belum tersedia. Muat ulang halaman.');
                $this->reviews->changeListStatus($request->user(), $registration, (int) $version, $data['status'], $data['review_notes'] ?? null);
            }
        }, 3);

        return back()->with('success', 'Status pengajuan Yudisium disimpan.');
    }

    public function updatePlagiarism(Request $request, GraduationRegistration $graduationRegistration)
    {
        $this->authorizeReviewer($request);
        $registration = $this->reviews->updatePlagiarism($request->user(), $graduationRegistration, $request->all());
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'book_plagiarism_percent' => $registration->book_plagiarism_percent,
                'article_plagiarism_percent' => $registration->article_plagiarism_percent, 'version' => $registration->lock_version]);
        }

        return redirect()->route('admin.graduation-registrations.show', $registration)->with('success', 'Koreksi plagiasi disimpan.');
    }

    public function updatePredicate(Request $request, GraduationRegistration $graduationRegistration)
    {
        $this->authorizeReviewer($request);
        $registration = $this->reviews->updatePredicate($request->user(), $graduationRegistration, $request->all());
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'version' => $registration->lock_version]);
        }

        return redirect()->route('admin.graduation-registrations.show', $registration)->with('success', 'Koreksi predikat kelulusan disimpan.');
    }

    public function cancelApproval(Request $request, GraduationRegistration $graduationRegistration)
    {
        $this->authorizeReviewer($request);
        $data = $request->validate(['version' => ['required', 'integer', 'min:0']]);
        $registration = $this->reviews->cancelApproval($request->user(), $graduationRegistration, (int) $data['version']);

        return $this->returnedToReview($request, $registration);
    }

    public function reopenRejected(Request $request, GraduationRegistration $graduationRegistration)
    {
        $this->authorizeReviewer($request);
        $data = $request->validate(['version' => ['required', 'integer', 'min:0']]);
        $registration = $this->reviews->reopenRejected($request->user(), $graduationRegistration, (int) $data['version']);

        return $this->returnedToReview($request, $registration);
    }

    private function returnedToReview(Request $request, GraduationRegistration $registration)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'status' => $registration->status, 'version' => $registration->lock_version]);
        }

        return redirect()->route('admin.graduation-registrations.show', $registration)->with('success', 'Pengajuan kembali menunggu peninjauan.');
    }

    public function export(Request $request)
    {
        $this->authorizeReviewer($request);
        $filters = ReviewSemesterFilter::resolve($this->queries->filters($request));

        return $this->exports->download($this->queries->query($filters)->with(['documents', 'period'])->orderByDesc('id')->get());
    }
}
