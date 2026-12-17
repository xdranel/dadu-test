<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\ExamPublishedSession;
use App\Models\Lecturer;
use App\Models\RoomBookingRequest;
use App\Models\StudentCourse;
use App\Support\WeeklyRoomScheduleNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExamPublication
{
    public function change(int $semesterId, string $type, bool $published): array
    {
        return DB::transaction(function () use ($semesterId, $type, $published): array {
            AcademicPeriod::whereKey($semesterId)->lockForUpdate()->firstOrFail();
            $period = ExamPeriod::where('academic_period_id', $semesterId)->where('type', $type)
                ->lockForUpdate()->firstOrFail();
            if (! $published) {
                $period->published_at = null;
                $period->save();

                return ['published' => 0, 'skipped' => 0];
            }

            $classes = ExamClassSchedule::where('exam_period_id', $period->id)->with('activeRoomBookings.room')->get();
            $courses = StudentCourse::where('academic_period_id', $semesterId)
                ->whereIn('course_code', $classes->pluck('course_code')->unique())
                ->get(['course_code', 'course_class', 'student_number', 'lecturer_code'])
                ->groupBy(fn (StudentCourse $row) => $this->classKey($row->course_code, $row->course_class ?? ''));
            $lecturerCodes = $courses->collapse()->pluck('lecturer_code')
                ->merge($classes->flatMap(fn (ExamClassSchedule $class) => [
                    $class->assessmentData()['lecturer_1'] ?? null,
                    $class->assessmentData()['lecturer_2'] ?? null,
                ]))->filter()->unique()->values();
            $lecturers = Lecturer::whereIn('lecturer_code', $lecturerCodes)->get()
                ->keyBy(fn (Lecturer $lecturer) => mb_strtoupper(trim($lecturer->lecturer_code)));

            ExamPublishedSession::where('exam_period_id', $period->id)->delete();
            $publishedClasses = 0;
            foreach ($classes as $class) {
                $roster = $courses->get($this->classKey($class->course_code, $class->course_class), collect());
                if ($this->writeClass($period, $class, $roster, $lecturers)) {
                    $publishedClasses++;
                }
            }

            $period->published_at = now();
            $period->save();

            return ['published' => $publishedClasses, 'skipped' => $classes->count() - $publishedClasses];
        }, 3);
    }

    private function writeClass(ExamPeriod $period, ExamClassSchedule $class, Collection $roster, Collection $lecturers): bool
    {
        $data = $class->assessmentData();
        $start = $class->proposed_starts_at;
        $end = $class->proposed_ends_at;
        $method = mb_strtoupper(trim((string) ($data['method'] ?? '')));
        $assessment = trim((string) ($data['assessment'] ?? ''));

        if (! $start || ! $end || $start >= $end || $start < $period->exam_starts_at || $end > $period->exam_ends_at
            || $start->toDateString() !== $end->toDateString() || $roster->isEmpty()
            || $assessment === '' || mb_strtoupper($assessment) === \App\Support\ExamPlottingOptions::NO_ASSESSMENT
            || (! $class->usesPhysicalRoom() && $method !== 'TAKE HOME ATAU DIKERJAKAN FROM ANYWHERE')) {
            return false;
        }

        $numbers = $roster->pluck('student_number')->uniqueStrict();
        if ($class->splitsParticipants() && $class->usesPhysicalRoom()) {
            if ($numbers->contains(fn (string $nim) => preg_match('/^[0-9]+$/D', $nim) !== 1)) {
                return false;
            }
            $groups = $numbers->groupBy(fn (string $nim) => (int) substr($nim, -1) % 2 ? 'odd' : 'even');
        } else {
            $groups = collect(['all' => $numbers]);
        }

        $bookings = $class->activeRoomBookings->keyBy('exam_participant_group');
        if ($class->usesPhysicalRoom() && ($bookings->count() !== $groups->count() || $groups->contains(
            fn (Collection $students, string $group) => ! $this->bookingMatches($bookings->get($group), $class, $students->count())
        ))) {
            return false;
        }

        $codes = collect([$data['lecturer_1'] ?? null, $data['lecturer_2'] ?? null])->merge($roster->pluck('lecturer_code'));
        $names = $codes->filter()->map(fn ($code) => mb_strtoupper(trim((string) $code)))->filter()
            ->unique()->map(fn ($code) => $lecturers->get($code)?->full_name ?: $code)->values()->all();
        foreach ($groups as $group => $students) {
            $booking = $class->usesPhysicalRoom() ? $bookings->get($group) : null;
            $session = ExamPublishedSession::create([
                'exam_period_id' => $period->id,
                'exam_class_schedule_id' => $class->id,
                'room_booking_request_id' => $booking?->id,
                'participant_group' => $group,
                'starts_at' => $start,
                'ends_at' => $end,
                'details' => [
                    'course_code' => $class->course_code,
                    'course_name' => $class->course_name,
                    'class' => $class->course_class,
                    'room' => $booking?->room?->room_code,
                    'lecturers' => $names,
                    'assessment' => $assessment,
                    'rules' => $data['rules'] ?? null,
                ],
            ]);
            foreach ($students->chunk(500) as $batch) {
                DB::table('exam_published_participants')->insert($batch->map(fn (string $nim) => [
                    'exam_published_session_id' => $session->id,
                    'student_number' => $nim,
                ])->values()->all());
            }
        }

        return true;
    }

    private function bookingMatches(?RoomBookingRequest $booking, ExamClassSchedule $class, int $participants): bool
    {
        return $booking && $booking->room && $booking->room->capacity >= $participants
            && $booking->start_date->toDateString().' '.$booking->start_time === $class->proposed_starts_at->format('Y-m-d H:i:s')
            && $booking->end_date->toDateString().' '.$booking->end_time === $class->proposed_ends_at->format('Y-m-d H:i:s');
    }

    private function classKey(string $code, string $class): string
    {
        return WeeklyRoomScheduleNormalizer::courseKey($code)."\0".WeeklyRoomScheduleNormalizer::courseKey($class);
    }
}
