<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\RoomBookingRequest;
use App\Services\ExamProctorIdentityPrint;
use App\Services\ExamProctorSession;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ExamPrintController extends Controller
{
    public function __construct(private ExamProctorSession $sessions) {}

    public function attendance(string $type, ExamClassSchedule $schedule, RoomBookingRequest $booking): Response
    {
        abort_unless($schedule->period->type === $type
            && $schedule->activeRoomBookings()->whereKey($booking->id)->exists(), 404);

        return $this->attendancePdf(collect([$booking]));
    }

    public function attendanceBatch(Request $request, string $type, ExamPeriod $period): Response
    {
        abort_unless($period->type === $type, 404);
        $ids = $this->selected($request);

        $schedules = ExamClassSchedule::where('exam_period_id', $period->id)->whereKey($ids)
            ->with('activeRoomBookings')->get();
        if ($schedules->count() !== count($ids) || $schedules->contains(fn ($schedule) => $schedule->activeRoomBookings->isEmpty())) {
            throw ValidationException::withMessages(['selected' => 'Pilih jadwal yang sudah memiliki ruang pada periode ujian ini.']);
        }

        return $this->attendancePdf($schedules->flatMap->activeRoomBookings);
    }

    public function identities(Request $request, ExamPeriod $period, ExamProctorIdentityPrint $identities): Response
    {
        $ids = $this->selected($request);
        $bookings = RoomBookingRequest::activeExamRooms()->whereKey($ids)
            ->whereHas('examClassSchedule', fn ($query) => $query->where('exam_period_id', $period->id))
            ->whereHas('examProctor.user')->whereHas('examProctor', fn ($query) => $query->whereIn('kind', ['student', 'staff']))
            ->with('examProctor.user')->orderBy('start_date')->orderBy('start_time')->orderBy('id')->get();

        if ($bookings->count() !== count($ids)) {
            throw ValidationException::withMessages(['selected' => 'Pilih jadwal dengan pengawas mahasiswa atau pegawai pada periode ujian ini.']);
        }

        $assignments = $bookings->pluck('examProctor')->unique('user_id');
        $profiles = $identities->profiles($period, $assignments);
        $photos = [];
        $missing = [];
        foreach ($assignments as $assignment) {
            $profile = $profiles->get($assignment->user_id);
            $image = $profile?->kind === $assignment->kind ? $identities->image($profile) : null;
            if ($image) {
                $photos[] = $image;
            } else {
                $missing[] = $assignment->user->name;
            }
        }

        if ($missing) {
            throw ValidationException::withMessages(['selected' => 'Foto identitas belum lengkap atau tidak dapat dibaca untuk '.implode(', ', $missing).'.']);
        }

        return $this->pdf('exams.print.identities', ['pages' => array_chunk($photos, 8)], 'Bukti-Pengawas-'.strtoupper($period->type).'.pdf');
    }

    private function attendancePdf(Collection $bookings): Response
    {
        $bookings = $bookings->sortBy(fn (RoomBookingRequest $booking) => [$booking->start_date, $booking->start_time, $booking->id]);
        $pages = [];
        foreach ($bookings as $booking) {
            $participants = $this->sessions->participants($booking)->chunk(25);
            $codes = $this->sessions->lecturerCodes($booking->examClassSchedule)->implode(', ');
            foreach ($participants->isEmpty() ? [collect()] : $participants as $page => $students) {
                $pages[] = compact('booking', 'codes', 'students') + ['offset' => $page * 25];
            }
        }

        return $this->pdf('exams.print.attendance', compact('pages'), 'Presensi-Ujian.pdf');
    }

    private function selected(Request $request): array
    {
        $selection = $request->validate([
            'selected' => ['required', 'array', 'list', 'max:20'],
            'selected.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [
            'selected.*' => 'Pilih maksimal 20 baris pada halaman ini.',
            'selected.*.*' => 'Pilihan baris tidak valid.',
        ]);

        return $selection['selected'];
    }

    private function pdf(string $view, array $data, string $filename): Response
    {
        $response = Pdf::loadView($view, $data)->setPaper('a4', 'portrait')->download($filename);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
