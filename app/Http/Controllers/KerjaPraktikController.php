<?php

namespace App\Http\Controllers;

use App\Models\KerjaPraktikApplication;
use App\Models\KerjaPraktikDocumentReview;
use App\Models\KerjaPraktikDocumentReviewEvent;
use App\Models\KerjaPraktikFormGuide;
use App\Models\KerjaPraktikParticipant;
use App\Models\KerjaPraktikReport;
use App\Models\KerjaPraktikStatusHistory;
use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use App\Services\KerjaPraktikReviewExport;
use App\Services\KerjaPraktikReviewQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class KerjaPraktikController extends Controller
{
    private const REPORT_PDFS = ['acceptance_letter', 'completion_letter', 'presentation_minutes', 'final_report', 'academic_logbook', 'field_logbook'];
    private const ACTIVE_STATUSES = ['diajukan', 'diproses_akademik', 'surat_diterbitkan'];

    public function index()
    {
        $user = auth()->user();
        $student = $this->studentFor($user);
        $applications = $this->applicationsFor($student);
        $stage1Summary = $applications->first()?->documentReviewSummary();
        $stage2Available = $applications->contains(fn ($application) => in_array($application->status, ['surat_diterbitkan', 'selesai'], true));
        return view('kerja_praktik.index', compact('student', 'applications', 'stage2Available', 'stage1Summary'));
    }

    public function form(Request $request)
    {
        $stage = $request->query('stage', 'application');
        abort_unless(in_array($stage, ['application', 'report'], true), 404);
        $user = $request->user();
        $student = $this->studentFor($user);
        $applications = $this->applicationsFor($student);
        $stage2Available = $applications->contains(fn ($application) => in_array($application->status, ['surat_diterbitkan', 'selesai'], true));
        if ($stage === 'report' && ! $stage2Available) {
            return redirect()->route('kerja-praktik.index')->with('error', 'Tahap Pelaporan KP terkunci sampai Surat Pengantar KP diterbitkan.');
        }
        $reportableApplications = $applications->filter(fn ($application) => $application->status === 'surat_diterbitkan' && $application->reports->isEmpty());
        $last = KerjaPraktikApplication::where('user_id', $user->id)->latest()->first();
        $gpa = $student?->gpa;
        $eligible = $student && $student->status === 'Aktif' && $gpa !== null && (float) $gpa > 2.0;
        $awaitingDecision = $last && in_array($last->status, ['diajukan', 'diproses_akademik'], true);
        $pendingAgain = (bool) $awaitingDecision;
        $hasOpenIssuedApplication = $applications->contains(fn ($application) => $application->status === 'surat_diterbitkan' && $application->reports->isEmpty());
        $letterIssuedAt = $this->letterIssuedAt($last);
        $countdownEndsAt = $letterIssuedAt?->copy()->addDays(21);
        $hasUnreportedIssuedApplication = $last && $last->status === 'surat_diterbitkan' && $last->reports->isEmpty();
        $cooldownActive = $hasUnreportedIssuedApplication && $countdownEndsAt && $countdownEndsAt->isFuture();
        $needsHistoryDocument = (bool) ($hasUnreportedIssuedApplication || ($last && $last->status === 'ditolak'));
        $allowedHistoryDocumentTypes = $hasUnreportedIssuedApplication && $cooldownActive
            ? ['rejection_letter', 'cancellation_letter']
            : ($hasUnreportedIssuedApplication ? ['cancellation_letter'] : ($needsHistoryDocument ? ['rejection_letter', 'cancellation_letter'] : []));
        $historyCheck = $applications->isEmpty() ? 'none' : 'found';
        $activeMembership = $student ? KerjaPraktikParticipant::with('application.owner')->where('student_number', $student->student_number)->whereNotNull('active_lock_key')->first() : null;
        $blockingMembership = $activeMembership && $activeMembership->application->user_id !== $user->id;
        $canSubmitApplication = $eligible && ! $blockingMembership && ! $pendingAgain
            && (! $hasOpenIssuedApplication || ($hasUnreportedIssuedApplication && $letterIssuedAt));
        $revisionApplications = $applications->filter(fn ($application) =>
            (int) $application->user_id === (int) $user->id
            && in_array($application->status, ['diajukan', 'diproses_akademik'], true)
            && $application->documentReviews->contains(fn ($review) => $review->status === 'revision_requested')
        );
        $advisorName = $student?->academic_advisor;
        $advisorCode = null;
        if ($student && ! $advisorName) {
            $grad = \App\Models\GraduationRegistration::where('student_number', $student->student_number)->latest()->first();
            $advisorName = $grad?->academic_advisor_name;
            $advisorCode = $grad?->academic_advisor_code;
        }
        $advisors = collect();
        if ($student && ($advisorName || $advisorCode)) {
            $advisors = Lecturer::query()->where('study_program', $student->study_program)
                ->where(function ($query) use ($advisorName, $advisorCode) {
                    if ($advisorName) $query->where('name', $advisorName)->orWhere('name', 'like', '%'.$advisorName.'%');
                    if ($advisorCode) $query->orWhere('lecturer_code', $advisorCode)->orWhere('nip_ypt', $advisorCode)->orWhere('nidn', $advisorCode);
                })->orderBy('name')->get();
        }
        $userProfile = $student ? User::where(fn ($query) => $query->where('employee_id', $student->student_number)->orWhere('username', $student->student_number))->first() : null;
        $guides = KerjaPraktikFormGuide::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()->groupBy('slot');
        $historyLetterGuides = collect($guides->get(KerjaPraktikFormGuide::SLOT_HISTORY, collect()))
            ->concat($guides->get(KerjaPraktikFormGuide::SLOT_CANCELLATION, collect()))
            ->concat($guides->get(KerjaPraktikFormGuide::SLOT_REJECTION, collect()))
            ->sortBy('sort_order')->values();
        return view('kerja_praktik.form', compact('stage', 'student', 'eligible', 'gpa', 'last', 'applications', 'pendingAgain', 'needsHistoryDocument', 'allowedHistoryDocumentTypes', 'letterIssuedAt', 'countdownEndsAt', 'cooldownActive', 'historyCheck', 'hasOpenIssuedApplication', 'blockingMembership', 'activeMembership', 'canSubmitApplication', 'reportableApplications', 'stage2Available', 'guides', 'historyLetterGuides', 'advisors', 'userProfile', 'advisorName', 'revisionApplications'));
    }

    private function applicationsFor(?Student $student)
    {
        if (! $student) return collect();
        return KerjaPraktikParticipant::with(['application.owner', 'application.reports', 'application.histories', 'application.participants', 'application.documentReviews.events'])
            ->where('student_number', $student->student_number)->latest()->get()
            ->pluck('application')->filter()->unique('id')->sortByDesc('created_at')->values();
    }

    private function letterIssuedAt(?KerjaPraktikApplication $application): ?Carbon
    {
        if (! $application) return null;
        $issuedAt = $application->letter_issued_at
            ?: $application->histories()->where('to_status', 'surat_diterbitkan')->latest()->value('created_at');
        return $issuedAt ? Carbon::parse($issuedAt) : null;
    }

    public function memberLookup(string $nim)
    {
        $query = trim($nim);
        if (mb_strlen($query) < 2) return response()->json(['suggestions' => []]);
        $students = Student::where(function ($builder) use ($query) {
            $builder->where('student_number', 'like', $query.'%')
                ->orWhere('name', 'like', '%'.$query.'%');
        })->orderByRaw('CASE WHEN student_number = ? THEN 0 ELSE 1 END', [$query])->orderBy('name')->limit(8)->get();
        $suggestions = $students->map(function (Student $student) {
            $participant = KerjaPraktikParticipant::with('application.owner')->where('student_number', $student->student_number)->whereNotNull('active_lock_key')->first();
            $isSelf = $student->student_number === (auth()->user()->nim ?? auth()->user()->username);
            return [
                'name' => $student->name,
                'student_number' => $student->student_number,
                'study_program' => $student->study_program,
                'gpa' => $student->gpa,
                'eligible' => $student->status === 'Aktif' && $student->gpa !== null && (float) $student->gpa > 2.0,
                'active_student' => $student->status === 'Aktif',
                'available' => ! $participant && ! $isSelf && $student->status === 'Aktif',
                'blocked_status' => $isSelf ? 'ketua kelompok' : ($student->status !== 'Aktif' ? 'status mahasiswa '.$student->status : ($participant ? str_replace('_', ' ', $participant->application->status) : null)),
                'group_leader' => $participant?->application?->student_name,
            ];
        })->values();
        return response()->json(['suggestions' => $suggestions]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $student = $this->studentFor($user);
        if (! $student || $student->status !== 'Aktif' || $student->gpa === null || (float) $student->gpa <= 2.0) {
            return back()->withInput()->with('error', 'Pengajuan hanya dapat dikirim oleh mahasiswa berstatus Aktif dengan IPK di atas 2,00.');
        }
        $last = KerjaPraktikApplication::where('user_id', $user->id)->latest()->first();
        $ownActiveParticipant = KerjaPraktikParticipant::with('application')->where('student_number', $student->student_number)->whereNotNull('active_lock_key')->first();
        if ($ownActiveParticipant && $ownActiveParticipant->application->user_id !== $user->id) {
            throw ValidationException::withMessages(['member_nims' => 'NIM Anda sudah terdaftar sebagai anggota pada pengajuan '.$ownActiveParticipant->application->student_name.' ('.str_replace('_', ' ', $ownActiveParticipant->application->status).'). Anda tidak dapat mengirim pengajuan lain selama pengajuan kelompok tersebut aktif.']);
        }
        if ($last && in_array($last->status, ['diajukan', 'diproses_akademik'], true)) {
            return back()->withInput()->with('error', 'Pengajuan terakhir masih diproses. Tunggu keputusan Akademik sebelum mengajukan kembali.');
        }
        $issuedWithoutReport = $last && $last->status === 'surat_diterbitkan' && ! $last->reports()->exists();
        $letterIssuedAt = $issuedWithoutReport ? $this->letterIssuedAt($last) : null;
        $issuedCooldownEndsAt = $letterIssuedAt?->copy()->addDays(21);
        if ($issuedWithoutReport && ! $issuedCooldownEndsAt) {
            return back()->withInput()->with('error', 'Tanggal penerbitan Surat Pengantar belum tercatat. Hubungi Akademik sebelum mengajukan pembatalan atau pengajuan ulang.');
        }
        $issuedCooldownActive = $issuedCooldownEndsAt && $issuedCooldownEndsAt->isFuture();
        $historyDocumentRequired = (bool) ($issuedWithoutReport || ($last && $last->status === 'ditolak'));
        $allowedHistoryTypes = $issuedWithoutReport && $issuedCooldownActive
            ? ['rejection_letter', 'cancellation_letter']
            : ($issuedWithoutReport ? ['cancellation_letter'] : ($historyDocumentRequired ? ['rejection_letter', 'cancellation_letter'] : []));
        $historyDocumentKey = $request->input('history_document_type');
        if ($historyDocumentRequired && ! in_array($historyDocumentKey, $allowedHistoryTypes, true)) {
            throw ValidationException::withMessages(['history_document_type' => 'Pilih jenis Surat Penolakan atau Surat Pembatalan yang sesuai dengan keterangan.']);
        }
        if ($historyDocumentRequired && ! $request->hasFile('history_document')) {
            throw ValidationException::withMessages(['history_document' => 'Unggah Surat Penolakan/Pembatalan dalam format PDF.']);
        }
        $request->validate([
            'phone' => ['required','string','max:30'],
            'company_name' => ['required','string','max:255'], 'company_address' => ['required','string','max:3000'],
            'planned_start' => ['required','date'], 'planned_end' => ['required','date','after_or_equal:planned_start'],
            'proposal_title' => ['required','string','max:255'],
            'member_nims' => ['nullable','array','max:2'], 'member_nims.*' => ['nullable','distinct','string','max:30'],
            'proposal' => ['required','file','mimes:pdf','max:20480'],
            'history_document_type' => [$historyDocumentRequired ? 'required' : 'prohibited', 'nullable', 'in:rejection_letter,cancellation_letter'],
            'history_document' => [$historyDocumentRequired ? 'required' : 'prohibited', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        $memberNims = collect($request->input('member_nims', []))->filter()->map(fn($nim) => trim($nim))->unique()->values();
        if ($memberNims->count() !== count(array_filter($request->input('member_nims', [])))) {
            throw ValidationException::withMessages(['member_nims' => 'NIM anggota harus berbeda dan tidak boleh sama dengan ketua kelompok.']);
        }
        if ($memberNims->contains($student->student_number)) throw ValidationException::withMessages(['member_nims' => 'Ketua kelompok tidak dapat dimasukkan kembali sebagai anggota.']);
        if ($memberNims->contains(auth()->user()->username) || $memberNims->contains(auth()->user()->employee_id)) throw ValidationException::withMessages(['member_nims' => 'NIM ketua kelompok tidak dapat dimasukkan kembali sebagai anggota.']);
        $members = [];
        foreach ($memberNims as $nim) {
            $member = Student::where('student_number', $nim)->first();
            if (! $member) throw ValidationException::withMessages(['member_nims' => "Mahasiswa dengan NIM {$nim} tidak ditemukan."]);
            if ($member->status !== 'Aktif' || $member->gpa === null || (float) $member->gpa <= 2.0) throw ValidationException::withMessages(['member_nims' => "{$member->name} (NIM {$nim}) harus berstatus Aktif dan memiliki IPK di atas 2,00."]);
            $members[] = ['student_number' => $member->student_number, 'name' => $member->name, 'study_program' => $member->study_program, 'gpa' => $member->gpa];
        }
        $grad = \App\Models\GraduationRegistration::where('student_number', $student->student_number)->latest()->first();
        $waliName = $student->academic_advisor ?: $grad?->academic_advisor_name;
        $waliCode = $grad?->academic_advisor_code;
        $advisorQuery = Lecturer::where('study_program', $student->study_program);
        if ($waliName) $advisorQuery->where(function ($q) use ($waliName) { $q->where('name', $waliName)->orWhere('name', 'like', '%'.$waliName.'%'); });
        elseif ($waliCode) $advisorQuery->where(function ($q) use ($waliCode) { $q->where('lecturer_code', $waliCode)->orWhere('nip_ypt', $waliCode)->orWhere('nidn', $waliCode); });
        $advisor = $advisorQuery->orderBy('name')->first();
        $resolvedAdvisorName = $advisor?->full_name ?? $advisor?->name ?? $waliName;
        $resolvedAdvisorCode = $advisor?->lecturer_code ?: $waliCode;

        $stored = [];
        try {
            $stored['proposal'] = $request->file('proposal')->store('kerja-praktik/'.$student->student_number, 'private');
            if ($historyDocumentRequired) $stored[$historyDocumentKey] = $request->file('history_document')->store('kerja-praktik/'.$student->student_number, 'private');
            DB::transaction(function () use ($request, $user, $student, $members, $resolvedAdvisorName, $resolvedAdvisorCode, $stored, $last, $issuedWithoutReport, $historyDocumentKey, &$application) {
                $participantNims = collect([$student->student_number])->merge(collect($members)->pluck('student_number'))->unique()->sort()->values();
                $lockedStudents = Student::whereIn('student_number', $participantNims)->orderBy('student_number')->lockForUpdate()->get()->keyBy('student_number');
                foreach ($participantNims as $nim) {
                    $lockedStudent = $lockedStudents->get($nim);
                    if (! $lockedStudent || $lockedStudent->status !== 'Aktif' || $lockedStudent->gpa === null || (float) $lockedStudent->gpa <= 2.0) {
                        throw ValidationException::withMessages(['member_nims' => 'Ketua dan anggota harus berstatus Aktif dan memiliki IPK di atas 2,00 saat pengajuan dikirim.']);
                    }
                }

                $cancelPrevious = $issuedWithoutReport && isset($stored[$historyDocumentKey]);
                $conflicts = KerjaPraktikParticipant::with('application')->whereIn('student_number', $participantNims)
                    ->whereNotNull('active_lock_key')->lockForUpdate()->get();
                foreach ($conflicts as $conflict) {
                    $canCancelThis = $cancelPrevious && $conflict->application_id === $last->id && $conflict->application->user_id === $user->id;
                    if (! $canCancelThis) {
                        throw ValidationException::withMessages(['member_nims' => $conflict->student_name.' (NIM '.$conflict->student_number.') sudah tergabung dalam pengajuan aktif '.$conflict->application->student_name.'. Satu mahasiswa hanya dapat terdaftar pada satu pengajuan KP aktif.']);
                    }
                }
                if ($cancelPrevious) {
                    $oldStatus = $last->status;
                    $last->update(['status' => 'dibatalkan', 'admin_note' => 'Dibatalkan mahasiswa dengan melampirkan '.str($historyDocumentKey)->replace('_', ' ')->title().'.']);
                    $last->participants()->whereNotNull('active_lock_key')->update(['active_lock_key' => null]);
                    KerjaPraktikStatusHistory::create(['application_id' => $last->id, 'user_id' => $user->id, 'from_status' => $oldStatus, 'to_status' => 'dibatalkan', 'note' => str($historyDocumentKey)->replace('_', ' ')->title().' diunggah untuk pengajuan ulang.']);
                }
                $application = KerjaPraktikApplication::create([
                    'user_id' => $user->id, 'student_number' => $student->student_number, 'student_name' => $student->name,
                    'study_program' => $student->study_program, 'phone' => $request->phone, 'advisor_name' => $resolvedAdvisorName, 'advisor_code' => $resolvedAdvisorCode,
                    'company_name' => $request->company_name, 'company_address' => $request->company_address,
                    'planned_start' => $request->planned_start, 'planned_end' => $request->planned_end,
                    'proposal_title' => $request->proposal_title, 'members' => $members, 'documents' => $stored, 'status' => 'diajukan',
                ]);
                foreach (array_keys($stored) as $documentKey) {
                    if (in_array($documentKey, ['proposal', 'rejection_letter', 'cancellation_letter'], true)) {
                        $documentReview = KerjaPraktikDocumentReview::create(['application_id' => $application->id, 'document_key' => $documentKey, 'status' => 'pending']);
                        KerjaPraktikDocumentReviewEvent::create([
                            'document_review_id' => $documentReview->id,
                            'event_type' => 'submitted',
                            'file_path' => $stored[$documentKey],
                            'user_id' => $user->id,
                        ]);
                    }
                }
                foreach ($participantNims as $nim) {
                    $member = $nim === $student->student_number ? $student : Student::where('student_number', $nim)->firstOrFail();
                    $participantUser = User::where('employee_id', $nim)->orWhere('username', $nim)->first();
                    KerjaPraktikParticipant::create([
                        'application_id' => $application->id, 'student_number' => $nim,
                        'user_id' => $participantUser?->id, 'student_name' => $member->name,
                        'study_program' => $member->study_program,
                        'participant_role' => $nim === $student->student_number ? 'ketua' : 'anggota',
                        'active_lock_key' => $nim,
                    ]);
                }
                KerjaPraktikStatusHistory::create(['application_id' => $application->id, 'user_id' => $user->id, 'to_status' => 'diajukan', 'note' => 'Pengajuan dikirim mahasiswa.']);
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path) Storage::disk('private')->delete($path);
            if ($e instanceof QueryException && in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw ValidationException::withMessages(['member_nims' => 'Salah satu mahasiswa sudah terdaftar pada pengajuan aktif lain. Periksa kembali NIM anggota.']);
            }
            throw $e;
        }
        return redirect()->route('kerja-praktik.index')->with('success', 'Pengajuan Kerja Praktik berhasil dikirim ke Akademik.');
    }

    public function report(Request $request, KerjaPraktikApplication $application)
    {
        $studentNumber = $request->user()->nim ?? $request->user()->username;
        abort_unless(KerjaPraktikParticipant::where('application_id', $application->id)->where('student_number', $studentNumber)->exists(), 403);
        if ($application->status !== 'surat_diterbitkan' || $application->reports()->exists()) return back()->with('error', 'Pelaporan tersedia setelah Surat Pengantar KP diterbitkan.');
        $request->validate([
            'actual_start' => ['required','date'], 'actual_end' => ['required','date','after_or_equal:actual_start'],
            'presentation_date' => ['required','date'],
            'documents.acceptance_letter' => ['required','file','mimes:pdf','max:20480'],
            'documents.completion_letter' => ['required','file','mimes:pdf','max:20480'],
            'documents.presentation_minutes' => ['required','file','mimes:pdf','max:20480'],
            'documents.final_report' => ['required','file','mimes:pdf','max:20480'],
            'documents.academic_logbook' => ['required','file','mimes:pdf','max:20480'],
            'documents.field_logbook' => ['required','file','mimes:pdf','max:20480'],
            'documents.openlib_capture' => ['required','image','mimes:jpg,jpeg,png','max:10240'],
        ]);
        $paths = [];
        try {
            foreach (array_merge(self::REPORT_PDFS, ['openlib_capture']) as $key) $paths[$key] = $request->file("documents.{$key}")->store('kerja-praktik/'.$application->student_number.'/laporan', 'private');
            DB::transaction(function () use ($request, $application, $paths, $studentNumber) {
                $application = KerjaPraktikApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
                if ($application->status !== 'surat_diterbitkan' || $application->reports()->exists()) {
                    throw ValidationException::withMessages(['application' => 'Pelaporan sudah dikirim atau Surat Pengantar KP belum diterbitkan.']);
                }
                abort_unless(KerjaPraktikParticipant::where('application_id', $application->id)->where('student_number', $studentNumber)->exists(), 403);
                $start = \Illuminate\Support\Carbon::parse($request->actual_start)->startOfDay();
                $end = \Illuminate\Support\Carbon::parse($request->actual_end)->startOfDay();
                KerjaPraktikReport::create(['application_id' => $application->id, 'user_id' => $request->user()->id,
                    'actual_start' => $start, 'actual_end' => $end, 'total_days' => $start->diffInDays($end) + 1,
                    'presentation_date' => $request->presentation_date, 'documents' => $paths]);
                $old = $application->status; $application->update(['status' => 'selesai']);
                $application->participants()->whereNotNull('active_lock_key')->update(['active_lock_key' => null]);
                KerjaPraktikStatusHistory::create(['application_id' => $application->id, 'user_id' => $request->user()->id, 'from_status' => $old, 'to_status' => 'selesai', 'note' => 'Pelaporan KP dikirim.']);
            });
        } catch (\Throwable $e) { foreach ($paths as $path) Storage::disk('private')->delete($path); throw $e; }
        return back()->with('success', 'Pelaporan KP tersimpan. Status KP diperbarui menjadi Selesai.');
    }

    public function adminIndex(Request $request, KerjaPraktikReviewQuery $reviewQuery)
    {
        $filters = $reviewQuery->filters($request);
        $applications = $reviewQuery->query($filters)
            ->with(['reports', 'histories', 'participants', 'documentReviews.events'])
            ->latest()->paginate(15)->appends($filters);
        $counts = $reviewQuery->counts($filters);
        $studyPrograms = KerjaPraktikApplication::whereNotNull('study_program')->where('study_program', '!=', '')
            ->distinct()->orderBy('study_program')->pluck('study_program');
        $statusLabels = KerjaPraktikReviewQuery::STATUSES;

        return view('kerja_praktik.admin', compact('applications', 'filters', 'counts', 'studyPrograms', 'statusLabels'));
    }

    public function export(Request $request, KerjaPraktikReviewQuery $reviewQuery, KerjaPraktikReviewExport $export)
    {
        $filters = $reviewQuery->filters($request);
        $applications = $reviewQuery->query($filters)->with(['participants', 'documentReviews.events'])
            ->latest()->get();

        return $export->download($applications);
    }

    public function review(Request $request, KerjaPraktikApplication $application)
    {
        $request->validate([
            'action' => ['required','in:process,issue,reject'],
            'note' => ['nullable','string','max:3000'],
            'cover_letter' => [$request->input('action') === 'issue' ? 'required' : 'prohibited', 'file', 'mimes:pdf', 'max:20480'],
        ]);
        $allowed = match ($application->status) {
            'diajukan' => ['process', 'reject'],
            'diproses_akademik' => ['issue', 'reject'],
            default => [],
        };
        if (! in_array($request->action, $allowed, true)) return back()->with('error', 'Tindakan tersebut tidak sesuai dengan status pengajuan saat ini.');
        $next = ['process' => 'diproses_akademik', 'issue' => 'surat_diterbitkan', 'reject' => 'ditolak'][$request->action];
        $coverLetterPath = $request->hasFile('cover_letter')
            ? $request->file('cover_letter')->store('kerja-praktik/'.$application->student_number.'/surat-pengantar', 'private')
            : null;
        try {
        DB::transaction(function () use ($request, $application, $next, $coverLetterPath) {
            $application = KerjaPraktikApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $old = $application->status;
            $validActions = match ($old) {
                'diajukan' => ['process', 'reject'],
                'diproses_akademik' => ['issue', 'reject'],
                default => [],
            };
            if (! in_array($request->action, $validActions, true)) {
                throw ValidationException::withMessages(['action' => 'Status pengajuan sudah berubah. Muat ulang daftar pengajuan sebelum memproses.']);
            }
            if ($request->action === 'issue') {
                $documents = is_array($application->documents) ? $application->documents : [];
                $requiredKeys = collect(['proposal', 'rejection_letter', 'cancellation_letter'])
                    ->filter(fn ($key) => isset($documents[$key]))->values();
                if (! $requiredKeys->contains('proposal')) {
                    throw ValidationException::withMessages(['action' => 'Proposal KP belum tersedia untuk diverifikasi.']);
                }
                $verifiedKeys = $application->documentReviews()->whereIn('document_key', $requiredKeys)
                    ->where('status', 'verified')->pluck('document_key');
                if ($requiredKeys->diff($verifiedKeys)->isNotEmpty()) {
                    throw ValidationException::withMessages(['action' => 'Setujui semua dokumen wajib sebelum menerbitkan Surat Pengantar KP.']);
                }
            }
            $documents = $application->documents ?? [];
            if ($coverLetterPath) $documents['cover_letter'] = $coverLetterPath;
            $application->update(['status' => $next, 'admin_note' => $request->note, 'reviewed_by' => $request->user()->id,
                'documents' => $documents,
                'letter_issued_at' => $request->action === 'issue' ? now() : $application->letter_issued_at]);
            if ($next === 'ditolak') $application->participants()->whereNotNull('active_lock_key')->update(['active_lock_key' => null]);
            KerjaPraktikStatusHistory::create(['application_id' => $application->id, 'user_id' => $request->user()->id, 'from_status' => $old, 'to_status' => $next, 'note' => $request->note]);
        });
        } catch (\Throwable $e) {
            if ($coverLetterPath) Storage::disk('private')->delete($coverLetterPath);
            throw $e;
        }
        return back()->with('success', 'Status pengajuan diperbarui.');
    }

    public function previewReviewDocument(KerjaPraktikApplication $application, string $key)
    {
        abort_unless(auth()->user()->can('kerja_praktik_review'), 403);
        abort_unless(in_array($key, ['proposal', 'rejection_letter', 'cancellation_letter'], true), 404);
        $path = data_get($application->documents, $key);
        $disk = Storage::disk('private');
        abort_unless($path && $disk->exists($path), 404);
        abort_unless($disk->mimeType($path) === 'application/pdf', 415);

        return $disk->response($path, str($key)->replace('_', ' ')->title().'.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    public function previewReviewEvent(KerjaPraktikDocumentReviewEvent $event)
    {
        abort_unless(auth()->user()->can('kerja_praktik_review'), 403);
        $path = $event->file_path;
        $disk = Storage::disk('private');
        abort_unless($path && $disk->exists($path), 404);
        abort_unless($disk->mimeType($path) === 'application/pdf', 415);

        return $disk->response($path, 'Dokumen-KP-versi-'.$event->id.'.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    public function reviewDocument(Request $request, KerjaPraktikApplication $application, string $key)
    {
        abort_unless(in_array($key, ['proposal', 'rejection_letter', 'cancellation_letter'], true), 404);
        $data = $request->validate([
            'status' => ['required', 'in:verified,revision_requested,rejected'],
            'notes' => ['required_if:status,revision_requested,rejected', 'nullable', 'string', 'max:2000'],
            'version_event_id' => ['nullable', 'integer'],
        ], ['notes.required_if' => 'Isi catatan untuk dokumen yang diminta revisi atau ditolak.']);
        $path = data_get($application->documents, $key);
        abort_unless($path && Storage::disk('private')->exists($path), 404);
        abort_unless(Storage::disk('private')->mimeType($path) === 'application/pdf', 415);

        DB::transaction(function () use ($request, $application, $key, $data) {
            $locked = KerjaPraktikApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['diajukan', 'diproses_akademik'], true), 409);
            $review = KerjaPraktikDocumentReview::where('application_id', $locked->id)
                ->where('document_key', $key)->lockForUpdate()->first();
            if ($review && filled($data['version_event_id'] ?? null)) {
                $currentVersionId = $review->events()->whereIn('event_type', ['submitted', 'resubmitted'])->latest('id')->value('id');
                abort_unless((int) $currentVersionId === (int) $data['version_event_id'], 409, 'Dokumen sudah diperbarui. Muat ulang review sebelum mengambil keputusan.');
            }
            if (! $review) {
                $review = new KerjaPraktikDocumentReview(['application_id' => $locked->id, 'document_key' => $key]);
            }
            $review->status = $data['status'];
            $review->notes = $data['notes'] ?? null;
            $review->reviewed_by = $request->user()->id;
            $review->reviewed_at = now();
            $review->save();

            KerjaPraktikDocumentReviewEvent::create([
                'document_review_id' => $review->id,
                'event_type' => $data['status'],
                'file_path' => $path,
                'notes' => $data['notes'] ?? null,
                'user_id' => $request->user()->id,
            ]);

            if ($data['status'] === 'rejected') {
                $oldStatus = $locked->status;
                $note = 'Dokumen '.str($key)->replace('_', ' ')->title().' ditolak: '.($data['notes'] ?? '');
                $locked->update(['status' => 'ditolak', 'admin_note' => $note, 'reviewed_by' => $request->user()->id]);
                $locked->participants()->whereNotNull('active_lock_key')->update(['active_lock_key' => null]);
                KerjaPraktikStatusHistory::create(['application_id' => $locked->id, 'user_id' => $request->user()->id, 'from_status' => $oldStatus, 'to_status' => 'ditolak', 'note' => $note]);
            } elseif ($data['status'] === 'verified') {
                KerjaPraktikStatusHistory::create(['application_id' => $locked->id, 'user_id' => $request->user()->id, 'from_status' => $locked->status, 'to_status' => 'dokumen_disetujui', 'note' => 'Dokumen '.str($key)->replace('_', ' ')->title().' disetujui.']);
            } else {
                KerjaPraktikStatusHistory::create(['application_id' => $locked->id, 'user_id' => $request->user()->id, 'from_status' => $locked->status, 'to_status' => 'revisi_dokumen_diminta', 'note' => 'Revisi dokumen '.str($key)->replace('_', ' ')->title().' diminta: '.$data['notes']]);
            }
        }, 3);

        $message = match ($data['status']) {
            'verified' => 'Dokumen berhasil disetujui.',
            'revision_requested' => 'Revisi dokumen diminta. Mahasiswa dapat mengunggah perbaikan pada formulir KP.',
            default => 'Dokumen ditolak dan pengajuan ditutup.',
        };
        return back()->with('success', $message);
    }

    public function resubmitDocument(Request $request, KerjaPraktikApplication $application, string $key)
    {
        abort_unless(in_array($key, ['proposal', 'rejection_letter', 'cancellation_letter'], true), 404);
        abort_unless((int) $application->user_id === (int) $request->user()->id, 403);
        $data = $request->validate(['document' => ['required', 'file', 'mimes:pdf', 'max:20480']]);
        $newPath = $data['document']->store('kerja-praktik/'.$application->student_number.'/revisions', 'private');

        try {
            DB::transaction(function () use ($request, $application, $key, $newPath) {
                $locked = KerjaPraktikApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
                abort_unless(in_array($locked->status, ['diajukan', 'diproses_akademik'], true), 409);
                $review = KerjaPraktikDocumentReview::where('application_id', $locked->id)
                    ->where('document_key', $key)->lockForUpdate()->firstOrFail();
                abort_unless($review->status === 'revision_requested', 409);

                $documents = is_array($locked->documents) ? $locked->documents : [];
                $documents[$key] = $newPath;
                $locked->update(['documents' => $documents]);
                $review->update(['status' => 'pending', 'notes' => null, 'reviewed_by' => null, 'reviewed_at' => null]);
                KerjaPraktikDocumentReviewEvent::create([
                    'document_review_id' => $review->id,
                    'event_type' => 'resubmitted',
                    'file_path' => $newPath,
                    'user_id' => $request->user()->id,
                ]);
            }, 3);
        } catch (\Throwable $exception) {
            Storage::disk('private')->delete($newPath);
            throw $exception;
        }

        return back()->with('success', 'Dokumen revisi berhasil dikirim dan menunggu pemeriksaan Akademik.');
    }

    public function download(Request $request, string $type, int $id, string $key)
    {
        if ($type === 'application') { $record = KerjaPraktikApplication::findOrFail($id); $paths = $record->documents; }
        elseif ($type === 'report') { $record = KerjaPraktikReport::with('application')->findOrFail($id); $paths = $record->documents; }
        else abort(404);
        $studentNumber = $request->user()->nim ?? $request->user()->username;
        $isParticipant = $record instanceof KerjaPraktikApplication
            ? $record->participants()->where('student_number', $studentNumber)->exists()
            : $record->application->participants()->where('student_number', $studentNumber)->exists();
        abort_unless($request->user()->can('kerja_praktik_review') || $isParticipant, 403);
        abort_unless(isset($paths[$key]) && Storage::disk('private')->exists($paths[$key]), 404);
        return Storage::disk('private')->download($paths[$key]);
    }

    private function studentFor(User $user): ?Student
    {
        $nim = $user->nim ?? $user->username;
        return $nim ? Student::where('student_number', $nim)->first() : null;
    }
}
