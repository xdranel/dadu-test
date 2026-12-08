<?php

namespace App\Http\Controllers;

use App\Models\GraduationPeriod;
use App\Models\SidangTaPeriod;
use App\Services\SidangTaDraftAccess;
use App\Services\SidangTaStudentContext;
use App\Models\AcademicPeriod;
use App\Models\GraduationRegistration;
use App\Services\GraduationExecution;
use App\Services\GraduationDraftService;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $permissions = [
            'student_read' => $user->can('student_read'),
            'lecturer_read' => $user->can('lecturer_read'),
            'course_read' => $user->can('course_read'),
            'student_read_krs' => $user->can('student_read'),
            'jadwal_read' => $user->can('jadwal_read'),
            'room_read' => $user->can('room_read'),
            'document_category_read' => $user->can('document_category_read'),
            'document_read' => $user->can('document_read'),
            'public_document_read' => $user->can('public_document_read'),
            'graduation_registration_read' => $user->can('graduation_registration_read'),
            'graduation_registration_create' => $user->can('graduation_registration_create'),
            'graduation_registration_review' => $user->can('graduation_registration_review'),
            'sidang_ta_registration_read' => $user->can('sidang_ta_registration_read'),
            'sidang_ta_registration_create' => $user->can('sidang_ta_registration_create'),
            'sidang_ta_registration_review' => $user->can('sidang_ta_registration_review'),
            'grade_appeal_read' => $user->can('grade_appeal_read'),
            'grade_appeal_create' => $user->can('grade_appeal_create'),
            'grade_appeal_review' => $user->can('grade_appeal_review'),
            'queue_ticket_read' => $user->can('queue_ticket_read'),
        ];

        $roles = [
            'mahasiswa'   => $user->hasRole('mahasiswa'),
            'Akademik'    => $user->hasRole('Akademik'),
            'admin'       => $user->hasRole('admin'),
            'Petugas'     => $user->hasRole('Petugas'),
            'Pelaksana'   => $user->hasRole('Pelaksana'),
            'Pemimpin'    => $user->hasRole('Pemimpin'),
            'Pengamat'    => $user->hasRole('Pengamat'),
            'admin_or_staf_ssc' => $user->hasAnyRole('Akademik', 'admin', 'Petugas', 'Pelaksana'),
        ];
        $roles['admin_or_pegawai'] = $roles['admin_or_staf_ssc'];

        $graduationOpenPeriods = collect();
        $graduationUpcoming = null;
        if ($roles['mahasiswa'] && $user->canAny(['graduation_registration_read', 'graduation_registration_create'])) {
            $graduationOpenPeriods = GraduationPeriod::openForRegistration()->get();
            if ($graduationOpenPeriods->isEmpty()) {
                $graduationUpcoming = GraduationPeriod::inStudentSemester()->where('is_active', true)
                    ->where('open_at', '>', now())->orderBy('open_at')->orderBy('id')->first();
            }
        }

        $taOpenPeriods = collect();
        $taUpcomingPeriod = null;
        if ($roles['mahasiswa'] && $user->can('sidang_ta_registration_read')) {
            $taOpenPeriods = SidangTaPeriod::query()->openForRegistration()->get();
            if ($taOpenPeriods->isEmpty()) {
                $taUpcomingPeriod = SidangTaPeriod::query()->inStudentSemester()->where('is_active', true)
                    ->where('open_at', '>', now())->orderBy('open_at')->orderBy('id')->first();
            }
        }

        $studentNumber = null;
        if ($roles['mahasiswa']) {
            try {
                $studentNumber = app(SidangTaStudentContext::class)->studentFor($user)->student_number;
            } catch (ValidationException) {
                // Akun tanpa profil mahasiswa tetap dapat membuka beranda.
            }
        }
        $myGraduationRegistration = null;
        $taRegistrationLocked = $studentNumber !== null && $user->can('sidang_ta_registration_read')
            && (SidangTaDraftAccess::newRegistrationBlocker($studentNumber) !== null
                || \App\Models\SidangTaRegistration::where('student_number', $studentNumber)->whereIn('status', ['submitted', 'needs_review'])->exists());
        if ($studentNumber) {
            $graduationDrafts = app(GraduationDraftService::class);
            $graduationOpenPeriods = $graduationDrafts->availablePeriods($studentNumber, $graduationOpenPeriods);
            $graduationUpcoming = $graduationDrafts->availablePeriods($studentNumber, collect([$graduationUpcoming])->filter())->first();
            $taOpenPeriods = SidangTaDraftAccess::availablePeriods($studentNumber, $taOpenPeriods);
            $taUpcomingPeriod = SidangTaDraftAccess::availablePeriods($studentNumber,
                \Illuminate\Database\Eloquent\Collection::make([$taUpcomingPeriod])->filter())->first();
            $studentRegistrations = GraduationRegistration::where('student_number', $studentNumber);
            $myGraduationRegistration = $graduationDrafts->approvedRegistration($studentNumber)
                ?? (clone $studentRegistrations)
                    ->whereIn('status', [
                        GraduationRegistration::STATUS_SUBMITTED,
                        GraduationRegistration::STATUS_NEEDS_REVIEW,
                    ])->where('execution_result', '!=', 'failed')
                    ->latest()
                    ->first();
        }

        $graduationStats = null;
        if ($roles['admin_or_pegawai'] ?? false) {
            $graduationStats = [
                'total'        => GraduationRegistration::count(),
                'needs_review' => GraduationRegistration::where('status', GraduationRegistration::STATUS_NEEDS_REVIEW)->count(),
                'submitted'    => GraduationRegistration::where('status', GraduationRegistration::STATUS_SUBMITTED)->count(),
                'approved'     => GraduationRegistration::where('status', GraduationRegistration::STATUS_APPROVED)->count(),
                'rejected'     => GraduationRegistration::where('status', GraduationRegistration::STATUS_REJECTED)->count(),
            ];
        }

        $graduationReminder = 0;
        $graduationWaitingDocuments = 0;
        if (GraduationExecution::canManage($user) && ! session()->has('graduation_execution_reminder_shown')
            && ($semester = AcademicPeriod::current())) {
            $graduationReminder = GraduationRegistration::where('outcome_academic_period_id', $semester->id)
                ->where('execution_result', 'pending')->count();
            $graduationWaitingDocuments = app(GraduationExecution::class)->waitingDocumentsFromEarlierTerms($semester);
            if ($graduationReminder > 0 || $graduationWaitingDocuments > 0) {
                session(['graduation_execution_reminder_shown' => true]);
            }
        }

        return view('dashboard', compact(
            'permissions', 'roles', 'graduationOpenPeriods', 'graduationUpcoming', 'myGraduationRegistration', 'graduationStats',
            'taOpenPeriods', 'taUpcomingPeriod', 'taRegistrationLocked', 'graduationReminder', 'graduationWaitingDocuments'
        ));
    }
}
