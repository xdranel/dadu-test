<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Room;
use App\Services\ExamScheduleDetail;
use App\Support\ExamPlottingOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExamScheduleController extends Controller
{
    public function show(Request $request, string $type, ExamClassSchedule $schedule, ExamScheduleDetail $detail): View
    {
        $period = $this->period($type, $schedule);
        $data = $detail->data($request, $period, $schedule);
        $rooms = $request->user()->can('exams_assign_room')
            ? Room::where('status', 'Dapat Dipakai')->orderBy('room_code')->get(['id', 'room_code', 'capacity'])
            : collect();

        return view('exams.show', $data + [
            'type' => $type,
            'title' => ExamPeriod::LABELS[$type],
            'listUrl' => route('admin.exams.period.'.$type, ['academic_period_id' => $period->academic_period_id]),
            'detailUrl' => route('admin.exams.period.schedules.show', [$type, $schedule]),
            'filterIdentity' => [],
            'showProctors' => true,
            'canEditSlot' => $request->user()->can('exams_update'),
            'canAssignRooms' => $request->user()->can('exams_assign_room'),
            'rooms' => $rooms,
        ]);
    }

    public function update(Request $request, string $type, ExamClassSchedule $schedule): RedirectResponse
    {
        $data = $request->validate([
            'exam_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ], [
            'exam_date.*' => 'Pilih tanggal ujian yang valid.',
            'start_time.*' => 'Isi jam mulai ujian dalam format HH:MM.',
            'end_time.required' => 'Isi jam selesai ujian.',
            'end_time.date_format' => 'Isi jam selesai ujian dalam format HH:MM.',
            'end_time.after' => 'Jam selesai harus setelah jam mulai.',
        ]);
        $period = $this->period($type, $schedule);

        DB::transaction(function () use ($period, $schedule, $data): void {
            AcademicPeriod::whereKey($period->academic_period_id)->lockForUpdate()->firstOrFail();
            $calendar = ExamPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
            $draft = ExamClassSchedule::where('exam_period_id', $calendar->id)->lockForUpdate()->findOrFail($schedule->id);
            if ($draft->activeRoomBookings()->exists()) {
                throw ValidationException::withMessages(['exam_date' => 'Batalkan penetapan ruang sebelum mengubah tanggal atau jam ujian.']);
            }
            if (($draft->assessmentData()['assessment'] ?? null) === ExamPlottingOptions::NO_ASSESSMENT) {
                throw ValidationException::withMessages(['exam_date' => 'Kelas tanpa asesmen bersama tidak memerlukan slot ujian.']);
            }

            $start = $data['exam_date'].' '.$data['start_time'];
            $end = $data['exam_date'].' '.$data['end_time'];
            if ($start < $calendar->exam_starts_at->format('Y-m-d H:i') || $end > $calendar->exam_ends_at->format('Y-m-d H:i')) {
                throw ValidationException::withMessages(['exam_date' => 'Tanggal dan jam ujian harus berada dalam rentang pelaksanaan.']);
            }

            $draft->update(['proposed_starts_at' => $start, 'proposed_ends_at' => $end]);
        }, 3);

        return redirect()->route('admin.exams.period.schedules.show', [$type, $schedule])
            ->with('success', 'Tanggal dan jam ujian disimpan.');
    }

    private function period(string $type, ExamClassSchedule $schedule): ExamPeriod
    {
        return ExamPeriod::where('type', $type)->findOrFail($schedule->exam_period_id);
    }
}
