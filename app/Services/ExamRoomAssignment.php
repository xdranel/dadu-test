<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Room;
use App\Models\RoomBookingRequest;
use App\Models\User;
use App\Support\ExamPlottingOptions;
use App\Support\WeeklyRoomScheduleNormalizer;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamRoomAssignment
{
    public function __construct(
        private RoomAvailabilityService $availability,
        private RoomBookingTransitionService $transitions,
        private ExamTeachingSlot $teachingSlot,
        private ExamRoomPlacement $placement,
    ) {}

    public function assign(User $actor, string $type, ExamClassSchedule $schedule, array $overrides, bool $fromImport = false): int
    {
        return $this->inContext($type, $schedule, function (ExamPeriod $period, ExamClassSchedule $draft) use ($actor, $overrides, $schedule, $fromImport): int {
            if ($draft->activeRoomBookings()->exists()) {
                $this->invalid('Ruang ujian sudah ditetapkan. Batalkan penetapan sebelum memilih ruang kembali.');
            }
            $input = $draft->assessmentData();
            if ($fromImport) {
                if ($input != $schedule->assessmentData()
                    || $draft->getRawOriginal('proposed_starts_at') !== $schedule->getRawOriginal('proposed_starts_at')
                    || $draft->getRawOriginal('proposed_ends_at') !== $schedule->getRawOriginal('proposed_ends_at')
                    || RoomBookingRequest::where('exam_class_schedule_id', $draft->id)->where('booking_origin', 'exam')->exists()) {
                    $this->invalid('Jadwal atau penetapan ruang sudah berubah. Periksa jadwal tersimpan sebelum menetapkan ruang.');
                }
                if (! $draft->proposed_starts_at || ! $draft->proposed_ends_at) {
                    $this->invalid('Tanggal atau jam final belum lengkap. Lengkapi dari Detail Ujian.');
                }
                if (blank($input['assessment'] ?? null) || ExamPlottingOptions::isNoAssessment($input['assessment'])) {
                    $this->invalid('Periksa jenis asesmen terlebih dahulu sebelum menetapkan ruang.');
                }
            }
            if (! $draft->usesPhysicalRoom()) {
                $this->invalid('Penetapan ruang hanya tersedia untuk ujian onsite.');
            }

            $roster = $this->placement->roster($draft, $this->placement->courses($period->academic_period_id, [$draft->course_code]));
            $groups = $this->participantGroups($draft, $roster->pluck('student_number')->uniqueStrict());
            $primaryPosition = array_key_first($groups) === 'even' ? 2 : 1;
            $start = $draft->proposed_starts_at;
            $end = $draft->proposed_ends_at;
            $primaryRoomMissing = in_array(trim((string) ($input['room_'.$primaryPosition] ?? '')), ['', '-'], true)
                && empty($overrides['room_'.$primaryPosition.'_id']);
            $teaching = $draft->followsTeachingSchedule() && (! $start || ! $end || $primaryRoomMissing)
                ? $this->teachingSlot->resolve($period, $draft) : null;
            $start = $teaching['start'] ?? $start;
            $end = $teaching['end'] ?? $end;

            if (! $start || ! $end || $start->toDateString() !== $end->toDateString() || $start >= $end
                || $start < $period->exam_starts_at || $end > $period->exam_ends_at) {
                $this->invalid('Isi tanggal dan jam final dalam rentang pelaksanaan ujian sebelum menetapkan ruang.');
            }

            $rooms = Room::orderBy('id')->lockForUpdate()->get();
            $date = $start->toDateString();
            $startTime = $start->format('H:i:s');
            $endTime = $end->format('H:i:s');
            $free = $this->availability->freeRooms(
                $rooms->where('status', 'Dapat Dipakai'), $date, $startTime, $endTime, ignoreTeaching: true,
            );

            $requests = [];
            foreach ($groups as $group => $count) {
                $position = $group === 'even' ? 2 : 1;
                $label = trim((string) ($input['room_'.$position] ?? ''));
                $override = $overrides['room_'.$position.'_id'] ?? null;
                if ($position === $primaryPosition && $primaryRoomMissing) {
                    $override = $teaching['room_id'] ?? null;
                }
                $room = $this->selectedRoom($rooms, $label, $override);
                if ($room && (! $free->contains('id', $room->id) || $room->capacity < $count)) {
                    $this->invalid('Ruang '.$room->room_code.' tidak tersedia atau kapasitasnya kurang. Pilih ruang lain.');
                }
                $requests[] = ['group' => $group, 'participants' => $count, 'room' => $room];
            }

            $selected = array_values(array_filter(array_map(fn (array $r) => $r['room']?->id, $requests)));
            if (count($selected) !== count(array_unique($selected))) {
                $this->invalid('Ruang peserta ganjil dan genap harus berbeda.');
            }

            $requests = $this->placement->complete($requests, $free, $draft, $roster, $period->academic_period_id, $date);
            foreach ($requests as $request) {
                $room = $request['room'];
                $booking = RoomBookingRequest::create([
                    'user_id' => $actor->id, 'room_id' => $room->id, 'type' => 'single',
                    'start_date' => $date, 'end_date' => $date, 'start_time' => $startTime, 'end_time' => $endTime,
                    'purpose' => mb_substr(strtoupper($period->type).' '.$draft->course_code.' · '.$draft->course_class, 0, 255),
                    'participants' => $request['participants'], 'status' => 'approved', 'booking_origin' => 'exam',
                    'exam_class_schedule_id' => $draft->id, 'exam_participant_group' => $request['group'],
                ]);
                $booking->occurrences()->create(['usage_date' => $date, 'start_time' => $startTime, 'end_time' => $endTime]);
                $this->transitions->record($actor, $booking, 'pending', $fromImport ? 'Penetapan ruang ujian dari RAW Master' : 'Penetapan ruang ujian', []);
            }

            if (! $draft->proposed_starts_at || ! $draft->proposed_ends_at) {
                $draft->update(['proposed_starts_at' => $start, 'proposed_ends_at' => $end]);
            }

            return $period->academic_period_id;
        });
    }

    public function cancel(User $actor, string $type, ExamClassSchedule $schedule, string $reason): int
    {
        return $this->inContext($type, $schedule, function (ExamPeriod $period, ExamClassSchedule $draft) use ($actor, $reason): int {
            $bookings = $draft->activeRoomBookings()->orderBy('id')->lockForUpdate()->get();
            if ($bookings->isEmpty()) {
                $this->invalid('Jadwal ini belum memiliki penetapan ruang aktif.');
            }

            foreach ($bookings as $booking) {
                $before = $booking->getRawOriginal();
                $booking->update([
                    'status' => 'cancelled', 'cancellation_reason' => $reason,
                    'cancelled_by' => $actor->id, 'cancelled_at' => now(), 'admin_note' => $reason,
                ]);
                $this->transitions->record($actor, $booking, 'approved', $reason, $before);
            }

            return $period->academic_period_id;
        });
    }

    private function inContext(string $type, ExamClassSchedule $schedule, Closure $action): int
    {
        return DB::transaction(function () use ($type, $schedule, $action): int {
            // Use the same lock order as regular bookings and room schedule imports.
            AcademicPeriod::orderBy('id')->lockForUpdate()->get();
            $period = ExamPeriod::where('type', $type)->lockForUpdate()->findOrFail($schedule->exam_period_id);
            $draft = ExamClassSchedule::where('exam_period_id', $period->id)->lockForUpdate()->findOrFail($schedule->id);

            return $action($period, $draft);
        }, 3);
    }

    private function participantGroups(ExamClassSchedule $draft, Collection $numbers): array
    {
        if ($numbers->isEmpty()) {
            $this->invalid('Peserta KRS belum tersedia untuk mata kuliah dan kelas pada semester ini.');
        }
        if (! $draft->splitsParticipants()) {
            return ['all' => $numbers->count()];
        }

        $groups = ['odd' => 0, 'even' => 0];
        foreach ($numbers as $nim) {
            if (preg_match('/^[0-9]+$/D', $nim) !== 1) {
                $this->invalid('Ada NIM KRS yang tidak dapat dibagi menurut digit terakhir.');
            }
            $groups[(int) substr($nim, -1) % 2 ? 'odd' : 'even']++;
        }

        return array_filter($groups);
    }

    private function selectedRoom(Collection $rooms, string $label, ?int $override): ?Room
    {
        if ($override !== null) {
            return $rooms->firstWhere('id', $override) ?? $this->invalid('Ruangan yang dipilih sudah tidak tersedia.');
        }
        if ($label === '' || $label === '-') {
            return null;
        }
        $matches = $rooms->filter(fn (Room $room) => WeeklyRoomScheduleNormalizer::roomKey($room->room_code)
            === WeeklyRoomScheduleNormalizer::roomKey($label));
        if ($matches->count() !== 1) {
            $this->invalid('Kode ruang '.$label.' tidak ditemukan atau ambigu. Pilih ruang dari daftar.');
        }

        return $matches->first();
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['room_assignment' => $message]);
    }
}
