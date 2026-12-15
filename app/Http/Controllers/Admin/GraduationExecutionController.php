<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\GraduationExecutionSetting;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Services\GraduationExecution;
use App\Services\GraduationProgramAccess;
use App\Support\ReviewSemesterFilter;
use App\Support\ReviewPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Rap2hpoutre\FastExcel\FastExcel;

class GraduationExecutionController extends Controller
{
    public function __construct(private GraduationProgramAccess $programAccess) {}

    public function index(Request $request)
    {
        $program = $this->viewerProgram($request);
        $canManage = $program === null;
        $currentAcademicPeriod = AcademicPeriod::current();
        $filters = $this->filters($request, $currentAcademicPeriod, $canManage);
        $hasUserFilters = isset($filters['search']) || isset($filters['status']) || isset($filters['pending_reason'])
            || isset($filters['study_program']) || isset($filters['period']) || $filters['period_scope'] === 'current'
            || ($canManage && $request->filled('academic_period') && $filters['academic_period'] !== (string) $currentAcademicPeriod?->id);
        $rows = $this->query($filters, $program);
        $counts = (clone $rows)->groupBy('execution_result')->selectRaw('execution_result, count(*) as total')->pluck('total', 'execution_result')->all();
        $counts = ['total' => array_sum($counts)] + $counts + array_fill_keys(array_keys(GraduationExecution::RESULTS), 0);
        $filterParameters = $canManage ? $filters : Arr::except($filters, ['academic_period', 'period_scope']);
        $registrations = ReviewPagination::paginate($rows->orderByDesc('submitted_at')->orderByDesc('id'), $request, $filterParameters);
        $periodQuery = GraduationPeriod::orderBy('open_at')->orderBy('id');
        $periods = $canManage
            ? ReviewSemesterFilter::periods($periodQuery->get(), $filters)
            : $periodQuery->where('academic_period_id', $currentAcademicPeriod?->id ?? 0)->get();
        $studyPrograms = $canManage
            ? GraduationRegistration::executionParticipants()->whereNotNull('study_program')->distinct()->orderBy('study_program')->pluck('study_program')
            : collect();
        $activeSettings = $currentAcademicPeriod
            ? GraduationExecutionSetting::with('period')->where('is_active', true)
                ->whereHas('period', fn ($period) => $period->where('academic_period_id', $currentAcademicPeriod->id))
                ->orderBy('start_at')->get()
            : collect();
        $openPeriodIds = $canManage
            ? $activeSettings->filter(fn ($setting) => now()->between($setting->start_at, $setting->end_at))->pluck('graduation_period_id')->all()
            : [];
        $resultLabels = GraduationExecution::RESULTS;
        $pendingLabels = GraduationExecution::PENDING;

        return view('graduation_execution.index', compact('registrations', 'filters', 'filterParameters', 'hasUserFilters', 'counts', 'periods',
            'studyPrograms', 'currentAcademicPeriod', 'activeSettings', 'openPeriodIds', 'resultLabels', 'pendingLabels', 'canManage'));
    }

    private function viewerProgram(Request $request): ?string
    {
        if (GraduationExecution::canManage($request->user())) {
            return null;
        }

        $program = $this->programAccess->programFor($request->user(), GraduationProgramAccess::EXECUTION_PERMISSION);
        abort_if($program === null, 403);

        return $program;
    }

    private function filters(Request $request, ?AcademicPeriod $semester, bool $canManage = true): array
    {
        $input = ReviewSemesterFilter::normalizePeriod($request->query(), $canManage);
        $periodValue = $input['period'] ?? null;
        $isLegacyPeriod = is_scalar($periodValue) && ctype_digit((string) $periodValue);
        $period = Rule::exists('graduation_periods', $isLegacyPeriod ? 'id' : 'public_id');
        if (! $canManage) {
            unset($input['academic_period'], $input['period_scope'], $input['study_program']);
            $period->where('academic_period_id', $semester?->id ?? 0);
        }
        $values = Validator::make($input, [
            ...ReviewSemesterFilter::rules(),
            'period_scope' => ['nullable', Rule::in(['current', 'all'])],
            'search' => 'nullable|string|max:100',
            'period' => ['bail', 'nullable', $isLegacyPeriod ? 'integer' : 'uuid', $period],
            'status' => ['nullable', Rule::in(array_keys(GraduationExecution::RESULTS))],
            'pending_reason' => ['nullable', Rule::in(array_keys(GraduationExecution::PENDING))],
            'study_program' => 'nullable|string|max:150',
        ])->validate();

        if ($isLegacyPeriod) {
            $values['period'] = GraduationPeriod::findOrFail($values['period'])->getRouteKey();
        }

        return array_filter($values, fn ($value) => $value !== null && $value !== '')
            + ['academic_period' => $semester ? (string) $semester->id : ($canManage ? 'all' : null), 'period_scope' => 'all'];
    }

    private function query(array $filters, ?string $program = null): Builder
    {
        $effectiveSemester = static function (Builder $rows, int $semester): void {
            $rows->where(fn ($scope) => $scope->where('outcome_academic_period_id', $semester)
                ->orWhere(fn ($original) => $original->whereNull('outcome_academic_period_id')
                    ->whereHas('period', fn ($period) => $period->where('academic_period_id', $semester))));
        };
        $query = GraduationRegistration::executionParticipants()->with(['period', 'executionPeriod', 'outcomeAcademicPeriod']);
        if ($filters['academic_period'] === null) {
            $query->whereRaw('1 = 0');
        } elseif ($filters['academic_period'] === 'unlinked') {
            $query->whereNull('outcome_academic_period_id')->whereDoesntHave('period', fn ($period) => $period->whereNotNull('academic_period_id'));
        } elseif ($filters['academic_period'] !== 'all') {
            $effectiveSemester($query, (int) $filters['academic_period']);
        }
        if ($program !== null) {
            $this->programAccess->forProgram($query, $program);
        }

        if (isset($filters['period'])) {
            $period = GraduationPeriod::where('public_id', $filters['period'])->firstOrFail();
            $isFirst = GraduationExecution::firstPeriod($period->academic_period_id)?->is($period);
            $query->where(fn ($scope) => $scope->where('execution_period_id', $period->id)
                ->orWhere(fn ($source) => $source->whereNull('execution_period_id')->whereNull('outcome_academic_period_id')
                    ->where('graduation_period_id', $period->id))
                ->when($isFirst, fn ($carried) => $carried->orWhere(fn ($target) => $target
                    ->whereNull('execution_period_id')->where('outcome_academic_period_id', $period->academic_period_id))));
        } elseif ($filters['period_scope'] === 'current') {
            $query->where(function ($scope) {
                $open = GraduationExecutionSetting::open()->select('graduation_period_id');
                $scope->whereIn('execution_period_id', clone $open)
                    ->orWhere(fn ($source) => $source->whereNull('execution_period_id')->whereNull('outcome_academic_period_id')
                        ->whereIn('graduation_period_id', clone $open));
            });
        }

        return $query->when(isset($filters['search']), fn ($rows) => $rows->where(fn ($match) => $match
            ->where('student_name', 'like', '%'.$filters['search'].'%')->orWhere('student_number', 'like', '%'.$filters['search'].'%')))
            ->when($filters['status'] ?? null, fn ($rows, $status) => $rows->where('execution_result', $status))
            ->when($filters['pending_reason'] ?? null, fn ($rows, $reason) => $rows->where('execution_pending_reason', $reason))
            ->when($filters['study_program'] ?? null, fn ($rows, $program) => $rows->where('study_program', $program));
    }

    public function show(Request $request, GraduationRegistration $registration, GraduationExecution $execution)
    {
        $program = $this->viewerProgram($request);
        $canManage = $program === null;
        $currentAcademicPeriod = AcademicPeriod::current();
        if ($canManage) {
            abort_unless(GraduationRegistration::executionParticipants()->whereKey($registration->id)->exists(), 404);
            $registration->load(['period', 'executionPeriod', 'outcomeAcademicPeriod', 'logs' => fn ($logs) => $logs->whereIn('action', [
                'execution_carried', 'execution_outcome_set', 'execution_outcome_undone', 'execution_note_updated',
            ])->with('performer')]);
        } else {
            $registration = $this->query([
                'academic_period' => $currentAcademicPeriod?->id,
                'period_scope' => 'all',
            ], $program)->whereKey($registration->id)->firstOrFail();
        }
        $effectivePeriod = $execution->effectivePeriod($registration);
        $canEdit = $canManage && $effectivePeriod !== null && $effectivePeriod->academic_period_id !== null
            && $effectivePeriod->academic_period_id === $currentAcademicPeriod?->id
            && $effectivePeriod->executionSetting()->open()->exists();
        $resultLabels = GraduationExecution::RESULTS;
        $pendingLabels = GraduationExecution::PENDING;

        return view('graduation_execution.show', compact('registration', 'effectivePeriod', 'canEdit', 'resultLabels', 'pendingLabels', 'canManage'));
    }

    public function settings()
    {
        $currentAcademicPeriod = AcademicPeriod::current();
        $all = GraduationPeriod::with('executionSetting', 'academicPeriod')->orderBy('open_at')->orderBy('id')->get();
        $periods = $currentAcademicPeriod ? $all->where('academic_period_id', $currentAcademicPeriod->id) : collect();
        $historicalPeriods = $all->diff($periods)->filter(fn ($period) => $period->executionSetting !== null);

        return view('graduation_execution.settings', compact('periods', 'historicalPeriods', 'currentAcademicPeriod'));
    }

    public function updateSettings(Request $request, GraduationPeriod $period)
    {
        $values = $request->validate([
            'start_at' => 'required|date_format:Y-m-d\TH:i',
            'end_at' => 'required|date_format:Y-m-d\TH:i|after:start_at',
            'is_active' => 'sometimes|boolean',
        ], [], ['start_at' => 'mulai pelaksanaan', 'end_at' => 'selesai pelaksanaan']);

        DB::transaction(function () use ($period, $request, $values) {
            $active = AcademicPeriod::orderBy('id')->lockForUpdate()->get()->firstWhere('is_active', true);
            $period = GraduationPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
            abort_unless($active && $period->academic_period_id === $active->id, 422, 'Jadwal hanya dapat diatur pada semester akademik aktif.');
            $period->executionSetting()->updateOrCreate([], array_replace($values, ['is_active' => $request->boolean('is_active')]));
        }, 3);

        return back()->with('success', 'Jadwal pelaksanaan Yudisium disimpan.');
    }

    public function outcomes(Request $request, GraduationExecution $execution)
    {
        $values = $request->validate([
            'ids' => 'required|array|list|min:1|max:'.ReviewPagination::BULK_LIMIT,
            'ids.*' => 'required|integer|min:1|distinct',
            'versions' => 'required|array|max:'.ReviewPagination::BULK_LIMIT,
            'versions.*' => 'required|integer|min:0',
            'result' => ['required', Rule::in(array_keys(GraduationExecution::RESULTS))],
            'pending_reason' => ['exclude_unless:result,pending', 'required', Rule::in(array_keys(GraduationExecution::PENDING))],
        ]);
        foreach ($values['ids'] as $id) {
            Validator::make($values['versions'], [(string) $id => 'required|integer|min:0'],
                ['*.required' => 'Versi peserta belum tersedia. Muat ulang halaman.'])->validate();
        }
        $execution->write($request->user(), $values['ids'], $values['versions'], 'outcome', $values);

        return back()->with('success', 'Hasil pelaksanaan Yudisium disimpan.');
    }

    public function note(Request $request, GraduationRegistration $registration, GraduationExecution $execution)
    {
        $values = $request->validate(['version' => 'required|integer|min:0', 'notes' => 'nullable|string|max:2000']);
        $execution->write($request->user(), [$registration->id], [$registration->id => $values['version']], 'note', $values);

        return back()->with('success', 'Catatan manual disimpan.');
    }

    public function undo(Request $request, GraduationRegistration $registration, GraduationExecution $execution)
    {
        $version = $request->validate(['version' => 'required|integer|min:0'])['version'];
        $execution->write($request->user(), [$registration->id], [$registration->id => $version], 'undo');

        return back()->with('success', 'Hasil dibatalkan. Peserta kembali berstatus Pending.');
    }

    public function export(Request $request, GraduationExecution $execution)
    {
        $rows = $this->query($this->filters($request, AcademicPeriod::current()))->orderBy('id')->get()->map(fn ($registration) => [
            'NIM' => (string) $registration->student_number,
            'Mahasiswa' => $registration->student_name,
            'Prodi' => $registration->study_program,
            'Periode' => $execution->effectivePeriod($registration)?->name ?? 'Belum tersedia',
            'Hasil Yudisium' => GraduationExecution::RESULTS[$registration->execution_result],
            'Predikat Lulus' => $registration->executionPredicateLabel(),
            'Alasan Pending' => GraduationExecution::PENDING[$registration->execution_pending_reason] ?? '',
            'Catatan Input Manual' => $registration->execution_notes,
        ]);

        $response = (new FastExcel($rows))->escapeFormulas()->download('pelaksanaan-yudisium-'.now()->format('Y-m-d').'.xlsx');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
