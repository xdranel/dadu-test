<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\StudentCourse;
use App\Services\ExamAssessmentInput;
use App\Support\ExamPlottingOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExamAssessmentController extends Controller
{
    public function __construct(private ExamAssessmentInput $assessment) {}

    public function create(string $type, ExamPeriod $period): View
    {
        abort_unless($period->type === $type, 404);

        $classes = $this->krs($period)->whereNotExists(fn ($query) => $query->select('exam_class_schedules.id')
            ->from('exam_class_schedules')->where('exam_period_id', $period->id)
            ->whereColumn('exam_class_schedules.course_code', 'student_courses.course_code')
            ->whereColumn('exam_class_schedules.course_class', 'student_courses.course_class'))
            ->select('course_code', 'course_class')->selectRaw('MIN(id) AS id, MIN(course_name) AS course_name')
            ->groupBy('course_code', 'course_class')->orderBy('course_code')->orderBy('course_class')->get();

        return $this->form($period, null, $classes);
    }

    public function store(Request $request, string $type, ExamPeriod $period): RedirectResponse
    {
        abort_unless($period->type === $type, 404);
        $identity = $request->validate(['class_id' => ['required', 'integer', 'min:1']], [
            'class_id.*' => 'Pilih kelas dari KRS pada semester ujian ini.',
        ]);

        $schedule = DB::transaction(function () use ($request, $period, $identity): ExamClassSchedule {
            $period = $this->lockPeriod($period);
            $reference = $this->krs($period)->find($identity['class_id']);
            if (! $reference) {
                throw ValidationException::withMessages(['class_id' => 'Kelas ini tidak ditemukan di KRS pada semester ujian.']);
            }

            $key = $reference->only(['course_code', 'course_class']) + ['exam_period_id' => $period->id];
            if (ExamClassSchedule::where($key)->exists()) {
                throw ValidationException::withMessages(['class_id' => 'Kelas ini sudah memiliki jadwal pada periode ujian ini.']);
            }

            $input = $this->assessment->validate($request, $period);
            $slot = ExamPlottingOptions::isNoAssessment($input['assessment']) ? [] : $this->slot($request, $period);
            $roster = $this->krs($period)->where($reference->only(['course_code', 'course_class']))
                ->orderBy('lecturer_code')->get(['student_number', 'lecturer_code', 'study_program']);
            $codes = $roster->pluck('lecturer_code')->filter()->unique()->values();

            $schedule = new ExamClassSchedule($key + $slot + [
                'course_name' => $reference->course_name,
                'preview_participants' => $roster->pluck('student_number')->uniqueStrict()->count(),
                'import_data' => [],
            ]);
            $schedule->admin_input = $input + [
                'lecturer_1' => $codes->get(0),
                'lecturer_2' => $codes->get(1),
                'program' => $reference->study_program,
            ];
            $schedule->save();

            return $schedule;
        }, 3);

        return redirect()->route('admin.exams.period.schedules.show', [$type, $schedule])
            ->with('success', 'Jadwal ujian ditambahkan. Periksa ruang dan publikasi dari menu Ujian.');
    }

    public function edit(string $type, ExamClassSchedule $schedule): View
    {
        $period = $schedule->period;
        abort_unless($period->type === $type, 404);

        return $this->form($period, $schedule);
    }

    public function update(Request $request, string $type, ExamClassSchedule $schedule): RedirectResponse
    {
        $period = $schedule->period;
        abort_unless($period->type === $type, 404);

        DB::transaction(function () use ($request, $period, $schedule): void {
            $period = $this->lockPeriod($period);
            $draft = ExamClassSchedule::where('exam_period_id', $period->id)->lockForUpdate()->findOrFail($schedule->id);
            $previous = $draft->assessmentData();
            $input = $this->assessment->validate($request, $period, $previous);

            if ($draft->activeRoomBookings()->exists() && $this->changesRoomRequirements($previous, $input)) {
                throw ValidationException::withMessages(['assessment' => 'Batalkan penetapan ruang sebelum mengubah jenis, metode, waktu, atau pembagian ujian.']);
            }

            $draft->admin_input = $input + array_intersect_key($draft->admin_input ?? [], array_flip(['lecturer_1', 'lecturer_2', 'program']));
            if (ExamPlottingOptions::isNoAssessment($input['assessment'])) {
                $draft->fill(['proposed_starts_at' => null, 'proposed_ends_at' => null]);
            }
            $draft->save();
        }, 3);

        return redirect()->route('admin.exams.period.schedules.show', [$type, $schedule])
            ->with('success', 'Asesmen diperbarui. Mahasiswa mengikuti jadwal yang terakhir diterbitkan.');
    }

    private function form(ExamPeriod $period, ?ExamClassSchedule $schedule, ?Collection $classes = null): View
    {
        $values = $schedule?->assessmentData() ?? [];

        return view('exams.admin.assessment', [
            'period' => $period,
            'semester' => AcademicPeriod::findOrFail($period->academic_period_id),
            'schedule' => $schedule,
            'classes' => $classes,
            'values' => $values,
            'fields' => $this->assessment->fields($values),
            'noAssessment' => ExamPlottingOptions::NO_ASSESSMENT,
            'simultaneous' => ExamPlottingOptions::SIMULTANEOUS,
        ]);
    }

    private function lockPeriod(ExamPeriod $period): ExamPeriod
    {
        AcademicPeriod::whereKey($period->academic_period_id)->lockForUpdate()->firstOrFail();

        return ExamPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
    }

    private function krs(ExamPeriod $period): Builder
    {
        return StudentCourse::where('academic_period_id', $period->academic_period_id)
            ->whereNotNull('course_class')->where('course_class', '!=', '');
    }

    private function slot(Request $request, ExamPeriod $period): array
    {
        $slot = $request->validate([
            'exam_date' => ['required_with:start_time,end_time', 'nullable', 'date_format:Y-m-d'],
            'start_time' => ['required_with:exam_date,end_time', 'nullable', 'date_format:H:i'],
            'end_time' => ['required_with:exam_date,start_time', 'nullable', 'date_format:H:i', 'after:start_time'],
        ], [
            'exam_date.*' => 'Pilih tanggal ujian yang valid.',
            'start_time.*' => 'Isi jam mulai ujian dalam format HH:MM.',
            'end_time.after' => 'Jam selesai harus setelah jam mulai.',
            'end_time.*' => 'Isi jam selesai ujian dalam format HH:MM.',
        ]);
        if (empty($slot['exam_date'])) {
            return [];
        }

        $start = $slot['exam_date'].' '.$slot['start_time'];
        $end = $slot['exam_date'].' '.$slot['end_time'];
        if ($start < $period->exam_starts_at->format('Y-m-d H:i') || $end > $period->exam_ends_at->format('Y-m-d H:i')) {
            throw ValidationException::withMessages(['exam_date' => 'Tanggal dan jam ujian harus berada dalam rentang pelaksanaan.']);
        }

        return ['proposed_starts_at' => $start, 'proposed_ends_at' => $end];
    }

    private function changesRoomRequirements(array $previous, array $next): bool
    {
        foreach (['assessment', 'method', 'timing', 'split'] as $field) {
            if (($previous[$field] ?? null) !== ($next[$field] ?? null)) {
                return true;
            }
        }

        return ExamPlottingOptions::isSimultaneous($next['timing'] ?? null)
            && substr((string) ($previous['proposed_date'] ?? ''), 0, 10) !== $next['proposed_date'];
    }
}
