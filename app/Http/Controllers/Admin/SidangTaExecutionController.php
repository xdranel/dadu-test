<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveSidangTaExecutionRequest;
use App\Models\AcademicPeriod;
use App\Models\Lecturer;
use App\Models\Room;
use App\Models\SidangTaPeriod;
use App\Models\SidangTaRegistration;
use App\Models\SidangTaSchedule;
use App\Services\SidangTaBookingAdministration;
use App\Services\SidangTaExecutionExport;
use App\Services\SidangTaExecutionInfoService;
use App\Services\SidangTaExecutionOutcomeService;
use App\Services\SidangTaExecutionQuery;
use App\Services\SidangTaExecutionWindowService;
use App\Services\SidangTaHistoryPresenter;
use App\Services\SidangTaPlottingImportService;
use App\Services\SidangTaProgramAccess;
use App\Services\SidangTaSessionAvailability;
use App\Services\SidangTaStaffScheduling;
use App\Support\ReviewSemesterFilter;
use App\Support\ReviewPagination;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SidangTaExecutionController extends Controller
{
    public function index(Request $request, SidangTaExecutionQuery $query, SidangTaExecutionInfoService $info)
    {
        $canReview = $request->user()->can('review-sidang-ta');
        $scopedProgram = $canReview ? null : app(SidangTaProgramAccess::class)->programFor($request->user(), SidangTaProgramAccess::EXECUTION_PERMISSION);
        $scope = $scopedProgram === null ? null : app(SidangTaProgramAccess::class)->matchingPrograms($scopedProgram);
        $filters = $query->filters($request, $scope !== null);
        $hasUserFilters = $filters !== [];
        if ($canReview) {
            $filters = ReviewSemesterFilter::resolve($filters);
        }
        $counts = $query->counts($filters, $scope);
        $registrations = ReviewPagination::paginate(
            $query->query($filters, $scope)->with('period', 'roomSchedule.booking.room', 'roomSchedule.booking.occurrences', 'finalProject')
                ->orderByDesc('submitted_at')->orderByDesc('id'), $request, $filters);
        $information = $registrations->getCollection()->mapWithKeys(fn ($r) => [$r->id => $info->forRegistration($r, useLoadedRelations: true)]);
        $periodQuery = SidangTaPeriod::orderByDesc('id');
        if (! $canReview) {
            ReviewSemesterFilter::onlyCurrentSemester($periodQuery);
        }
        $periods = $periodQuery->get();
        $reviewPeriods = ReviewSemesterFilter::periods($periods, $filters);
        $periods = $reviewPeriods;
        $studyPrograms = $canReview ? SidangTaRegistration::whereNotNull('study_program')->distinct()->orderBy('study_program')->pluck('study_program') : collect();

        return view('sidang_ta_execution.admin.index', compact('canReview', 'filters', 'hasUserFilters', 'counts', 'registrations', 'information', 'periods', 'reviewPeriods', 'studyPrograms'));
    }

    public function settings(Request $request)
    {
        $academicPeriods = AcademicPeriod::latestPeriod()->get();
        $currentAcademicPeriod = $academicPeriods->firstWhere('is_active', true);
        $showPeriodHistory = $currentAcademicPeriod && $request->boolean('history');
        $periods = ReviewSemesterFilter::semesterPeriods(
            SidangTaPeriod::with(['academicPeriod', 'executionSetting'])->latest('id')->get(),
            $currentAcademicPeriod,
            $showPeriodHistory
        );

        return view('sidang_ta_registrations.admin.execution-settings', compact('periods', 'academicPeriods', 'currentAcademicPeriod', 'showPeriodHistory'));
    }

    public function show(Request $request, SidangTaRegistration $sidang_ta_registration, SidangTaExecutionInfoService $service)
    {
        app(SidangTaProgramAccess::class)->authorize($request->user(), $sidang_ta_registration, SidangTaProgramAccess::EXECUTION_PERMISSION);
        if (! $request->user()->can('review-sidang-ta')) {
            abort_unless($sidang_ta_registration->status === 'approved' || $sidang_ta_registration->roomSchedule()->exists(), 404);
        }

        return $this->detail($sidang_ta_registration, $service);
    }

    private function detail(SidangTaRegistration $registration, SidangTaExecutionInfoService $service, ?array $preview = null)
    {
        $registration->load('period.executionSetting', 'roomSchedule.booking.occurrences', 'roomSchedule.booking.room');
        $info = $service->forRegistration($registration);
        $canReview = request()->user()->can('review-sidang-ta');
        $events = app(SidangTaHistoryPresenter::class)->forExecution($registration, staff: $canReview);
        $rooms = $canReview ? app(SidangTaSessionAvailability::class)->eligibleRooms($registration->roomSchedule?->taType() ?? 'Individu')->sortBy('room_code') : collect();
        $preferredRoomId = $registration->roomSchedule?->preferred_room_id;
        if ($canReview && $preferredRoomId && ! $rooms->contains('id', $preferredRoomId)) {
            $preferred = Room::where('label', 'LAB')->where('status', 'Dapat Dipakai')->find($preferredRoomId);
            if ($preferred) {
                $rooms->push($preferred);
            }
        }
        $examiners = $canReview
            ? Lecturer::whereNotNull('lecturer_code')->where('lecturer_code', '<>', '')->orderBy('lecturer_code')->pluck('name', 'lecturer_code')
            : collect();

        return view('sidang_ta_execution.admin.show', compact('registration', 'info', 'preview', 'rooms', 'examiners', 'events'));
    }

    public function preview(Request $request, SidangTaRegistration $sidang_ta_registration, SidangTaStaffScheduling $service, SidangTaExecutionInfoService $info)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'imported_lab' => ['sometimes', 'boolean'],
        ]);
        $preview = $service->preview($request->user(), $sidang_ta_registration, $data['date'], $data['start_time'], $data['end_time'], (bool) ($data['imported_lab'] ?? false));
        if ($request->expectsJson()) {
            return response()->json($preview, headers: ['Cache-Control' => 'private, no-store']);
        }

        return response($this->detail($sidang_ta_registration, $info, $preview))
            ->header('Cache-Control', 'private, no-store');
    }

    public function confirm(Request $request, SidangTaRegistration $sidang_ta_registration, SidangTaStaffScheduling $service)
    {
        $data = $request->validate(['preview_token' => ['required', 'string', 'max:20000']]);
        $service->confirm($request->user(), $sidang_ta_registration, $data['preview_token']);

        return redirect()->route('admin.sidang-ta-execution.show', $sidang_ta_registration)->with('success', 'Jadwal sidang telah ditetapkan.');
    }

    public function plottingRooms(Request $request, SidangTaRegistration $sidang_ta_registration, SidangTaStaffScheduling $service)
    {
        $slot = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'ta_type' => ['sometimes', 'required', Rule::in(SidangTaSchedule::TA_TYPES)],
        ]);

        return response()->json($service->plottingRooms($request->user(), $sidang_ta_registration, $slot), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function outcome(Request $request, SidangTaRegistration $sidang_ta_registration, SidangTaExecutionOutcomeService $service)
    {
        $data = $request->validate(['status' => ['required', 'in:pending,passed,failed'], 'context_version' => ['required', 'integer', 'min:0'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $service->set($request->user(), $sidang_ta_registration, $data['status'], (int) $data['context_version'], $data['notes'] ?? null);

        return redirect()->route('admin.sidang-ta-execution.show', $sidang_ta_registration)->with('success', 'Hasil sidang diperbarui.');
    }

    public function plotting(Request $request, SidangTaRegistration $sidang_ta_registration, SidangTaBookingAdministration $service)
    {
        $data = $request->validate([
            'context_version' => ['required', 'integer', 'min:0'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'ta_type' => ['sometimes', 'required', Rule::in(SidangTaSchedule::TA_TYPES)],
            'examiner_1_code' => ['present', 'nullable', 'string', 'max:255'],
            'examiner_2_code' => ['present', 'nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ], [
            'examiner_1_code.present' => 'Pilih kode Penguji 1 yang terdaftar atau kosongkan pilihannya.',
            'examiner_2_code.present' => 'Pilih kode Penguji 2 yang terdaftar atau kosongkan pilihannya.',
        ]);
        $service->editPlotting($request->user(), $sidang_ta_registration, $data);

        return redirect()->route('admin.sidang-ta-execution.show', $sidang_ta_registration)->with('success', 'Data plotting jadwal disimpan.');
    }

    public function import(Request $request, SidangTaPlottingImportService $service)
    {
        $data = $request->validate(['period' => ['required', 'uuid', 'exists:sidang_ta_periods,public_id'], 'file' => ['required', 'file', 'mimes:xlsx', 'max:10240']]);
        $period = SidangTaPeriod::where('public_id', $data['period'])->firstOrFail();
        $result = $service->import($request->user(), $period, $request->file('file')->getRealPath());

        return redirect()->route('admin.sidang-ta-execution.index', ['period' => $period->getRouteKey()])->with('import_result', $result)
            ->with('success', 'Pemeriksaan impor plotting selesai. Lihat hasil impor untuk rincian penetapan jadwal.');
    }

    public function export(Request $request, SidangTaExecutionQuery $query, SidangTaExecutionExport $export)
    {
        $filters = ReviewSemesterFilter::resolve($query->filters($request));

        return $export->download($query->query($filters)->with('period', 'roomSchedule.booking.room', 'roomSchedule.booking.occurrences')->orderBy('student_number')->get());
    }

    public function plottingTemplate(SidangTaExecutionExport $export)
    {
        return $export->downloadTemplate();
    }

    public function update(SaveSidangTaExecutionRequest $request, SidangTaPeriod $period, SidangTaExecutionWindowService $service)
    {
        $data = $request->validated() + ['break_start_time' => null, 'break_end_time' => null];
        $service->save($request->user(), $period, $data, (int) $data['lock_version']);

        return back()->with('success', 'Jadwal pelaksanaan Sidang TA disimpan.');
    }
}
