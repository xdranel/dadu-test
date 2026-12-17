<?php

namespace App\Http\Controllers;

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Lecturer;
use App\Models\StudentCourse;
use App\Services\ExamLecturerAccess;
use App\Services\ExamScheduleDetail;
use App\Support\ExamPlottingOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExamLecturerController extends Controller
{
    public function __construct(private ExamLecturerAccess $access) {}

    public function index(Request $request, string $type): View
    {
        $lecturer = $this->lecturer($request);
        $filters = $request->validate([
            'academic_period_id' => ['nullable', 'integer', 'exists:academic_periods,id'],
        ], ['academic_period_id.*' => 'Pilih semester akademik yang tersedia.']);

        $semesters = AcademicPeriod::latestPeriod()->get();
        $semester = isset($filters['academic_period_id'])
            ? $semesters->firstWhere('id', $filters['academic_period_id'])
            : $semesters->firstWhere('is_active', true);
        $period = $semester ? ExamPeriod::where('academic_period_id', $semester->id)->where('type', $type)->first() : null;
        $classes = $period ? $this->teaching($period, $lecturer)
            ->select('course_code', 'course_class')->selectRaw('MIN(course_name) as course_name')
            ->groupBy('course_code', 'course_class')->orderBy('course_code')->orderBy('course_class')
            ->paginate(20)->withQueryString() : null;

        $drafts = $classes ? ExamClassSchedule::where('exam_period_id', $period->id)
            ->whereIn('course_code', $classes->pluck('course_code'))
            ->whereIn('course_class', $classes->pluck('course_class'))
            ->with('activeRoomBookings.room')->get()->keyBy(fn (ExamClassSchedule $draft) => $draft->course_code."\0".$draft->course_class)
            : collect();

        return view('exams.lecturer.index', [
            'type' => $type, 'title' => ExamPeriod::LABELS[$type], 'semester' => $semester, 'semesters' => $semesters,
            'period' => $period, 'classes' => $classes, 'drafts' => $drafts,
            'canPlot' => $period && $semester->is_active && $this->plottingOpen($period),
        ]);
    }

    public function show(Request $request, string $type, ExamPeriod $period, ExamScheduleDetail $detail): View
    {
        $lecturer = $this->lecturer($request);
        abort_unless($period->type === $type, 404);
        $identity = $this->classInput($request);
        $this->authorizeClass($period, $lecturer, $identity);
        $schedule = $this->draft($period, $identity);
        abort_if($schedule === null, 404);

        return view('exams.show', $detail->data($request, $period, $schedule) + [
            'type' => $type,
            'title' => ExamPeriod::LABELS[$type],
            'listUrl' => route('exams.lecturer.'.$type, ['academic_period_id' => $period->academic_period_id]),
            'detailUrl' => route('exams.lecturer.show', [$type, $period]),
            'filterIdentity' => $identity,
            'canEditSlot' => false,
            'canAssignRooms' => false,
        ]);
    }

    public function form(Request $request, string $type, ExamPeriod $period): View
    {
        $lecturer = $this->lecturer($request);
        $identity = $this->classInput($request);
        $this->ensureOpen($type, $period, AcademicPeriod::findOrFail($period->academic_period_id));
        $participants = $this->participants($period, $lecturer, $identity);
        $draft = $this->draft($period, $identity);
        abort_if($draft?->activeRoomBookings()->exists(), 403, 'Ruang ujian sudah ditetapkan. Hubungi admin untuk perubahan.');

        return view('exams.lecturer.form', [
            'type' => $type, 'title' => ExamPeriod::LABELS[$type], 'period' => $period, 'identity' => $identity,
            'course' => $participants->first(), 'count' => $participants->pluck('student_number')->uniqueStrict()->count(),
            'lecturerCodes' => $participants->pluck('lecturer_code')->filter()->unique()->take(2),
            'fields' => ExamPlottingOptions::FIELDS, 'noAssessment' => ExamPlottingOptions::NO_ASSESSMENT,
            'simultaneous' => ExamPlottingOptions::SIMULTANEOUS, 'values' => $draft?->assessmentData() ?? [],
        ]);
    }

    public function save(Request $request, string $type, ExamPeriod $period): RedirectResponse
    {
        $lecturer = $this->lecturer($request);
        $identity = $this->classInput($request);
        DB::transaction(function () use ($request, $type, $period, $lecturer, $identity): void {
            $semester = AcademicPeriod::whereKey($period->academic_period_id)->lockForUpdate()->firstOrFail();
            $current = ExamPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
            $this->ensureOpen($type, $current, $semester);
            $participants = $this->participants($current, $lecturer, $identity);
            $draft = $this->draft($current, $identity);
            abort_if($draft?->activeRoomBookings()->exists(), 403, 'Ruang ujian sudah ditetapkan. Hubungi admin untuk perubahan.');

            $input = $this->assessmentInput($request, $current);
            if ($draft === null) {
                $course = $participants->first();
                $draft = new ExamClassSchedule([
                    'exam_period_id' => $current->id,
                    'course_code' => $course->course_code,
                    'course_class' => $course->course_class,
                    'course_name' => $course->course_name,
                    'preview_participants' => $participants->pluck('student_number')->uniqueStrict()->count(),
                    'import_data' => [],
                ]);
            }

            $codes = $participants->pluck('lecturer_code')->filter()->unique()->values();
            $draft->lecturer_input = $input + [
                'lecturer_1' => $codes->get(0),
                'lecturer_2' => $codes->get(1),
                'program' => $participants->first()->study_program,
            ];
            $draft->save();
        }, 3);

        return redirect()->route('exams.lecturer.'.$type, ['academic_period_id' => $period->academic_period_id])
            ->with('success', 'Plotting ujian disimpan.');
    }

    private function lecturer(Request $request): Lecturer
    {
        $lecturer = $this->access->lecturerFor($request->user());
        abort_if($lecturer === null, 403, 'Akses plotting memerlukan akun dosen dan izin Kelola Ujian Kelas Sendiri.');

        return $lecturer;
    }

    private function teaching(ExamPeriod $period, Lecturer $lecturer): Builder
    {
        return StudentCourse::where('academic_period_id', $period->academic_period_id)
            ->where('lecturer_code', trim($lecturer->lecturer_code))
            ->whereNotNull('course_class')->where('course_class', '!=', '');
    }

    private function classInput(Request $request): array
    {
        return $request->validate([
            'course_code' => ['required', 'string', 'max:255'],
            'course_class' => ['required', 'string', 'max:255'],
        ], [
            'course_code.*' => 'Kode mata kuliah belum valid.',
            'course_class.*' => 'Kode kelas belum valid.',
        ]);
    }

    private function participants(ExamPeriod $period, Lecturer $lecturer, array $identity): Collection
    {
        $this->authorizeClass($period, $lecturer, $identity);

        return StudentCourse::where('academic_period_id', $period->academic_period_id)->where($identity)
            ->orderBy('lecturer_code')->get([
                'course_code', 'course_name', 'course_class', 'study_program', 'lecturer_code', 'student_number',
            ]);
    }

    private function authorizeClass(ExamPeriod $period, Lecturer $lecturer, array $identity): void
    {
        abort_unless($this->teaching($period, $lecturer)->where($identity)->exists(), 403, 'Kelas ini tidak tercatat sebagai kelas yang Anda ampu.');
    }

    private function draft(ExamPeriod $period, array $identity): ?ExamClassSchedule
    {
        return ExamClassSchedule::where('exam_period_id', $period->id)->where($identity)->first();
    }

    private function ensureOpen(string $type, ExamPeriod $period, AcademicPeriod $semester): void
    {
        abort_unless($period->type === $type, 404);
        abort_unless($semester->is_active && $this->plottingOpen($period), 403, 'Jadwal plotting dosen sudah ditutup atau belum dibuka.');
    }

    private function plottingOpen(ExamPeriod $period): bool
    {
        $at = now();

        return $at >= $period->plotting_starts_at && $at <= $period->plotting_ends_at;
    }

    private function assessmentInput(Request $request, ExamPeriod $period): array
    {
        $noAssessment = $request->input('assessment') === ExamPlottingOptions::NO_ASSESSMENT;
        $rules = $attributes = [];
        foreach (ExamPlottingOptions::FIELDS as $field => [$label, $choices]) {
            $rules[$field] = [$noAssessment && $field !== 'assessment' ? 'exclude' : 'required', 'string', Rule::in($choices)];
            $attributes[$field] = $label;
        }

        $isSimultaneous = ! $noAssessment && $request->input('timing') === ExamPlottingOptions::SIMULTANEOUS;
        $rules['proposed_date'] = [$isSimultaneous ? 'required' : 'exclude', 'date_format:Y-m-d',
            'after_or_equal:'.$period->exam_starts_at->toDateString(), 'before_or_equal:'.$period->exam_ends_at->toDateString()];
        foreach (['question_url', 'answer_url'] as $field) {
            $rules[$field] = [$noAssessment ? 'exclude' : 'nullable', 'string', 'url:https', 'max:2048'];
        }
        $rules['rules'] = [$noAssessment ? 'exclude' : 'nullable', 'string', 'max:2000'];

        $input = $request->validate($rules, [
            'required' => ':attribute wajib diisi.',
            'in' => 'Pilih :attribute dari pilihan yang tersedia.',
            'proposed_date.date_format' => 'Tanggal ujian serentak tidak valid.',
            'proposed_date.after_or_equal' => 'Tanggal ujian serentak berada di luar rentang pelaksanaan.',
            'proposed_date.before_or_equal' => 'Tanggal ujian serentak berada di luar rentang pelaksanaan.',
            'url' => ':attribute harus berupa tautan HTTPS yang valid.',
            'string' => ':attribute harus berupa teks.',
            'max' => ':attribute maksimal :max karakter.',
        ], $attributes + [
            'proposed_date' => 'Tanggal ujian serentak',
            'question_url' => 'URL soal ujian',
            'answer_url' => 'URL lembar jawaban',
            'rules' => 'Aturan ujian',
        ]);

        foreach (['question_url', 'answer_url'] as $field) {
            if (isset($input[$field]) && ! in_array(strtolower((string) parse_url($input[$field], PHP_URL_HOST)), ['drive.google.com', 'docs.google.com'], true)) {
                throw ValidationException::withMessages([$field => 'Gunakan tautan Google Drive atau Google Docs dengan akses lihat saja.']);
            }
        }

        return $input;
    }
}
