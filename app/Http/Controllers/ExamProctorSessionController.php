<?php

namespace App\Http\Controllers;

use App\Models\ExamPeriod;
use App\Models\ExamProctorNote;
use App\Models\RoomBookingRequest;
use App\Services\ExamProctorAccess;
use App\Services\ExamProctorSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExamProctorSessionController extends Controller
{
    public function __construct(private ExamProctorAccess $access, private ExamProctorSession $sessions) {}

    public function show(Request $request, RoomBookingRequest $booking): View
    {
        $this->authorizeSession($request, $booking);
        $booking->load('room', 'examClassSchedule.period');
        $schedule = $booking->examClassSchedule;
        $assessment = $schedule->assessmentData();
        $participants = $this->sessions->participants($booking)->values();
        $lecturers = $this->sessions->lecturerNames(collect([$booking]))->get($schedule->id);
        $notes = ExamProctorNote::where('room_booking_request_id', $booking->id)->with('student')->latest('id')->get();
        $canCancel = now()->lt($booking->examEndsAt());

        return view('exams.proctor.show', compact('booking', 'schedule', 'assessment', 'participants', 'lecturers', 'notes', 'canCancel'));
    }

    public function store(Request $request, RoomBookingRequest $booking): RedirectResponse
    {
        $this->authorizeSession($request, $booking);
        $data = $request->validate([
            'student_number' => ['required', 'string', 'max:50'],
            'body' => ['required', 'string', 'max:2000'],
        ], [
            'student_number.*' => 'Pilih peserta ujian di ruangan ini.',
            'body.*' => 'Isi catatan dengan maksimal 2.000 karakter.',
        ]);

        DB::transaction(function () use ($request, $booking, $data): void {
            ExamPeriod::whereKey($booking->examClassSchedule->exam_period_id)->lockForUpdate()->firstOrFail();
            $locked = RoomBookingRequest::activeExamRooms()->lockForUpdate()->findOrFail($booking->id);
            $this->authorizeSession($request, $locked);

            if (! $this->sessions->participants($locked)->pluck('nim')->containsStrict($data['student_number'])) {
                throw ValidationException::withMessages(['student_number' => 'Mahasiswa tersebut tidak terdaftar pada sesi dan ruangan ini.']);
            }

            ExamProctorNote::create($data + [
                'room_booking_request_id' => $locked->id,
                'user_id' => $request->user()->id,
            ]);
        }, 3);

        return redirect()->route('exams.proctor.show', $booking)->with('success', 'Catatan pengawas disimpan.');
    }

    public function destroy(Request $request, RoomBookingRequest $booking, ExamProctorNote $note): RedirectResponse
    {
        DB::transaction(function () use ($request, $booking, $note): void {
            $locked = RoomBookingRequest::activeExamRooms()->lockForUpdate()->findOrFail($booking->id);
            $this->authorizeSession($request, $locked);
            abort_unless(now()->lt($locked->examEndsAt()), 403, 'Hanya admin yang dapat membatalkan catatan setelah ujian selesai.');

            ExamProctorNote::where('room_booking_request_id', $locked->id)->where('user_id', $request->user()->id)
                ->lockForUpdate()->findOrFail($note->id)->delete();
        }, 3);

        return redirect()->route('exams.proctor.show', $booking)->with('success', 'Catatan pengawas dibatalkan.');
    }

    private function authorizeSession(Request $request, RoomBookingRequest $booking): void
    {
        $user = $request->user();
        $kind = $this->access->candidate($user)['kind'] ?? null;
        abort_unless($kind && $this->access->ownAssignments($user)->where('room_booking_request_id', $booking->id)
            ->where('kind', $kind)->exists(), 403);
        abort_if(now()->lt($booking->examStartsAt()), 403, 'Detail tersedia ketika ujian dimulai.');
    }
}
