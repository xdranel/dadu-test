<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Room;
use App\Models\RoomBookingRequest;
use App\Models\StudentCourse;
use App\Models\User;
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
    ) {}

    public function assign(User $actor, string $type, ExamClassSchedule $schedule, array $overrides): int
    {
        return $this->inContext($type, $schedule, function (ExamPeriod $period, ExamClassSchedule $draft) use ($actor, $overrides): int {
            if ($draft->activeRoomBookings()->exists()) {
                $this->invalid('Ruang ujian sudah ditetapkan. Batalkan penetapan sebelum memilih ruang kembali.');
            }
            $input = $draft->assessmentData();
            if (! $draft->usesPhysicalRoom()) {
                $this->invalid('Penetapan ruang hanya tersedia untuk ujian onsite.');
            }

            $start = $draft->proposed_starts_at;
            $end = $draft->proposed_ends_at;
            $firstRoomMissing = in_array(trim((string) ($input['room_1'] ?? '')), ['', '-'], true)
                && empty($overrides['room_1_id']);
            $teaching = $draft->followsTeachingSchedule() && (! $start || ! $end || $firstRoomMissing)
                ? $this->teachingSlot->resolve($period, $draft) : null;
            $start = $teaching['start'] ?? $start;
            $end = $teaching['end'] ?? $end;

            if (! $start || ! $end || $start->toDateString() !== $end->toDateString() || $start >= $end
                || $start < $period->exam_starts_at || $end > $period->exam_ends_at) {
                $this->invalid('Isi tanggal dan jam final dalam rentang pelaksanaan ujian sebelum menetapkan ruang.');
            }

            $groups = $this->participantGroups($period, $draft);
            $rooms = Room::orderBy('id')->lockForUpdate()->get()->sortBy('room_code', SORT_NATURAL);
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
                if ($position === 1 && $firstRoomMissing) {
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

            // Allocate the larger unassigned group first and reserve the explicit choices.
            usort($requests, fn (array $a, array $b) => $b['participants'] <=> $a['participants']);
            foreach ($requests as $request) {
                $room = $request['room'] ?? $free->first(fn (Room $candidate) =>
                    $candidate->isBookableClassroom() && $candidate->capacity >= $request['participants']
                    && ! in_array($candidate->id, $selected, true)
                );
                if (! $room) {
                    $this->invalid('Belum ada ruang kelas kosong dengan kapasitas cukup pada slot ini.');
                }
                $selected[] = $room->id;

                $booking = RoomBookingRequest::create([
                    'user_id' => $actor->id, 'room_id' => $room->id, 'type' => 'single',
                    'start_date' => $date, 'end_date' => $date, 'start_time' => $startTime, 'end_time' => $endTime,
                    'purpose' => mb_substr(strtoupper($period->type).' '.$draft->course_code.' · '.$draft->course_class, 0, 255),
                    'participants' => $request['participants'], 'status' => 'approved', 'booking_origin' => 'exam',
                    'exam_class_schedule_id' => $draft->id, 'exam_participant_group' => $request['group'],
                ]);
                $booking->occurrences()->create(['usage_date' => $date, 'start_time' => $startTime, 'end_time' => $endTime]);
                $this->transitions->record($actor, $booking, 'pending', 'Penetapan ruang ujian', []);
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

    private function participantGroups(ExamPeriod $period, ExamClassSchedule $draft): array
    {
        $numbers = StudentCourse::where('academic_period_id', $period->academic_period_id)
            ->where('course_code', $draft->course_code)->get(['course_class', 'student_number'])
            ->filter(fn (StudentCourse $row) =>
                mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $row->course_class ?? ''))) === $draft->course_class)
            ->pluck('student_number')->uniqueStrict();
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
