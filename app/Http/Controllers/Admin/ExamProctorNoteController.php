<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamClassSchedule;
use App\Models\ExamProctorNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExamProctorNoteController extends Controller
{
    public function update(Request $request, string $type, ExamClassSchedule $schedule, ExamProctorNote $note): RedirectResponse
    {
        $this->authorizeNote($type, $schedule, $note);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], [
            'body.*' => 'Isi catatan dengan maksimal 2.000 karakter.',
        ]);

        $note->update($data);

        return $this->redirectToDetail($request, $type, $schedule, $note)->with('success', 'Catatan pengawas diperbarui.');
    }

    public function destroy(Request $request, string $type, ExamClassSchedule $schedule, ExamProctorNote $note): RedirectResponse
    {
        $this->authorizeNote($type, $schedule, $note);
        $note->delete();

        return $this->redirectToDetail($request, $type, $schedule, $note)->with('success', 'Catatan pengawas dibatalkan.');
    }

    private function redirectToDetail(Request $request, string $type, ExamClassSchedule $schedule, ExamProctorNote $note): RedirectResponse
    {
        if ($request->input('return_to') === 'proctor' && $note->booking->status === 'approved') {
            return redirect()->route('admin.exam-proctors.show', $note->booking);
        }

        return redirect()->route('admin.exams.period.schedules.show', [$type, $schedule]);
    }

    private function authorizeNote(string $type, ExamClassSchedule $schedule, ExamProctorNote $note): void
    {
        abort_unless($schedule->period->type === $type && $note->booking->booking_origin === 'exam'
            && $note->booking->exam_class_schedule_id === $schedule->id, 404);
    }
}
