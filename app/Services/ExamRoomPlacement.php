<?php

namespace App\Services;

use App\Models\ExamClassSchedule;
use App\Models\Room;
use App\Models\RoomBookingRequest;
use App\Models\StudentCourse;
use App\Support\RoomFloorPlan;
use App\Support\WeeklyRoomScheduleNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ExamRoomPlacement
{
    public function __construct(private LecturerProgramAccess $programs) {}

    public function roster(ExamClassSchedule $schedule, Collection $courses): Collection
    {
        $code = WeeklyRoomScheduleNormalizer::courseKey($schedule->course_code);
        $class = WeeklyRoomScheduleNormalizer::courseKey($schedule->course_class);

        return $courses->filter(fn (StudentCourse $row) => WeeklyRoomScheduleNormalizer::courseKey($row->course_code) === $code
            && WeeklyRoomScheduleNormalizer::courseKey($row->course_class ?? '') === $class);
    }

    public function courses(int $semester, array $codes): Collection
    {
        return StudentCourse::where('academic_period_id', $semester)->whereIn('course_code', $codes)
            ->with('student:student_number,study_program')
            ->get(['course_code', 'course_class', 'student_number', 'study_program']);
    }

    public function complete(array $requests, Collection $free, ExamClassSchedule $schedule, Collection $roster, int $semester, string $date): array
    {
        $missing = array_filter($requests, fn (array $request) => $request['room'] === null);
        if (! $missing) {
            return $requests;
        }

        // Start with the larger group, then find a valid pair before recording either booking.
        uasort($requests, fn (array $a, array $b) => $b['participants'] <=> $a['participants']);
        $rooms = $this->rank($free, $schedule, $roster, $semester, $date);
        $keys = array_keys($requests);
        $first = $keys[0];
        $second = $keys[1] ?? null;
        $firstOptions = $this->options($requests[$first], $rooms);
        if ($second === null) {
            $requests[$first]['room'] = $firstOptions->first()
                ?? $this->invalid('Tidak ada rekomendasi ruang kelas kosong dengan kapasitas cukup. Periksa slot atau pilih ruang secara manual.');

            return $requests;
        }

        $secondOptions = $this->options($requests[$second], $rooms);
        foreach ($firstOptions as $room) {
            $neighbor = $secondOptions->first(fn (Room $candidate) => RoomFloorPlan::areAdjacent($room->room_code, $candidate->room_code));
            if ($neighbor) {
                $requests[$first]['room'] = $room;
                $requests[$second]['room'] = $neighbor;

                return $requests;
            }
        }

        $this->invalid('Tidak ada pasangan ruang kelas bersebelahan yang kosong dan cukup untuk peserta ganjil dan genap. Pilih kedua ruang secara manual atau ubah slot.');
    }

    private function options(array $request, Collection $rooms): Collection
    {
        return $request['room'] ? collect([$request['room']])
            : $rooms->filter(fn (Room $room) => $room->capacity >= $request['participants']);
    }

    private function rank(Collection $free, ExamClassSchedule $schedule, Collection $roster, int $semester, string $date): Collection
    {
        $currentPrograms = $this->programKeys($schedule, $roster);
        $same = collect();
        $other = collect();

        if ($currentPrograms !== []) {
            $bookings = RoomBookingRequest::activeExamRooms()->whereDate('start_date', $date)
                ->whereHas('examClassSchedule.period', fn ($query) => $query->where('academic_period_id', $semester))
                ->with(['examClassSchedule', 'room:id,room_code'])->get();
            $drafts = $bookings->pluck('examClassSchedule')->keyBy('id');
            $courses = $this->courses($semester, $drafts->pluck('course_code')->unique()->all())
                ->groupBy(fn (StudentCourse $row) => WeeklyRoomScheduleNormalizer::courseKey($row->course_code));
            $programs = $drafts->map(fn (ExamClassSchedule $draft) => $this->programKeys(
                $draft, $this->roster($draft, $courses->get(WeeklyRoomScheduleNormalizer::courseKey($draft->course_code), collect())),
            ));

            [$same, $other] = $bookings->filter(fn (RoomBookingRequest $booking) =>
                $programs->get($booking->exam_class_schedule_id) !== [])
                ->partition(fn (RoomBookingRequest $booking) => $programs->get($booking->exam_class_schedule_id) === $currentPrograms);
        }

        $sameIds = $same->pluck('room_id')->flip();
        $otherIds = $other->pluck('room_id')->flip();
        $locations = $same->pluck('room.room_code')->filter()->unique()->map(RoomFloorPlan::location(...))->filter()->groupBy('plan');

        return $free->filter(fn (Room $room) => $room->isBookableClassroom() && ! $otherIds->has($room->id))
            ->map(function (Room $room) use ($locations, $sameIds) {
                $location = RoomFloorPlan::location($room->room_code);
                $priority = $this->buildingPriority($room, $location);
                $peers = $location ? $locations->get($location['plan']) : null;
                $distance = $peers?->min(fn (array $peer) => hypot($location['x'] - $peer['x'], $location['y'] - $peer['y'])) ?? INF;

                return ['room' => $room, 'rank' => [$priority, ! $sameIds->has($room->id), $distance,
                    WeeklyRoomScheduleNormalizer::roomKey($room->room_code), $room->id]];
            })
            ->filter(fn (array $option) => $option['rank'][0] !== null)
            ->sortBy('rank')->pluck('room')->values();
    }

    private function buildingPriority(Room $room, ?array $location): ?int
    {
        return match ($location['plan'] ?? null) {
            'a1' => 0,
            'a2' => 1,
            'b1' => 3,
            default => match (true) {
                preg_match('/(?:^|\bGEDUNG[\s-]+)A$/i', trim((string) $room->building)) === 1 => 2,
                preg_match('/(?:^|\bGEDUNG[\s-]+)B$/i', trim((string) $room->building)) === 1 => 3,
                default => null,
            },
        };
    }

    private function programKeys(ExamClassSchedule $schedule, Collection $roster): array
    {
        $keys = $roster->map(fn (StudentCourse $row) => $this->programs->programKey(
            $row->student?->study_program ?: (string) $row->study_program,
        ));
        if ($keys->filter()->isEmpty()) {
            $fallback = $this->programs->programKey((string) ($schedule->assessmentData()['program'] ?? ''));

            return $fallback === '' ? [] : [$fallback];
        }
        if ($keys->containsStrict('')) {
            return [];
        }

        return $keys->unique()->sort()->values()->all();
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['room_assignment' => $message]);
    }
}
