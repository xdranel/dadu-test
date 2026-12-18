<?php

namespace App\Services;

use App\Models\ExamClassSchedule;
use App\Models\ExamPublishedSession;
use App\Models\Lecturer;
use App\Models\RoomBookingRequest;
use App\Models\Student;
use App\Models\StudentCourse;
use App\Support\WeeklyRoomScheduleNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExamProctorSession
{
    public function participants(RoomBookingRequest $booking): Collection
    {
        $snapshot = ExamPublishedSession::where('room_booking_request_id', $booking->id)->first();
        $group = $booking->exam_participant_group;
        if ($snapshot) {
            $numbers = DB::table('exam_published_participants')
                ->where('exam_published_session_id', $snapshot->id)->pluck('student_number');
        } else {
            $numbers = $this->courses($booking->examClassSchedule)->pluck('student_number');
        }

        $numbers = $numbers->filter(fn (string $nim) => match ($group) {
            'all' => true,
            'odd' => preg_match('/^[0-9]*[13579]$/D', $nim) === 1,
            'even' => preg_match('/^[0-9]*[02468]$/D', $nim) === 1,
            default => false,
        })->uniqueStrict()->sort()->values();

        $names = Student::whereIn('student_number', $numbers)->pluck('name', 'student_number');

        return $numbers->map(fn (string $nim) => ['nim' => $nim, 'name' => $names->get($nim) ?? 'Nama belum tersedia']);
    }

    public function lecturerNames(Collection $bookings): Collection
    {
        $codesByClass = $bookings->pluck('examClassSchedule')->unique('id')
            ->mapWithKeys(fn (ExamClassSchedule $class) => [$class->id => $this->lecturerCodes($class)]);
        $names = Lecturer::whereIn('lecturer_code', $codesByClass->collapse()->unique()->values())
            ->get(['lecturer_code', 'name', 'front_title', 'back_title'])
            ->mapWithKeys(fn (Lecturer $lecturer) => [mb_strtoupper(trim($lecturer->lecturer_code)) => $lecturer->full_name]);

        return $codesByClass->map(fn ($codes) => $codes->map(fn ($code) => $names->get($code) ?: $code)->implode(', '));
    }

    public function lecturerCodes(ExamClassSchedule $class): Collection
    {
        $assessment = $class->assessmentData();

        return $this->courses($class)->pluck('lecturer_code')
            ->merge([$assessment['lecturer_1'] ?? null, $assessment['lecturer_2'] ?? null])
            ->map(fn ($code) => mb_strtoupper(trim((string) $code)))
            ->reject(fn ($code) => $code === '' || $code === '-')->unique()->values();
    }

    private function courses(ExamClassSchedule $class): Collection
    {
        $classKey = WeeklyRoomScheduleNormalizer::courseKey($class->course_class);

        return StudentCourse::where('academic_period_id', $class->period->academic_period_id)
            ->where('course_code', $class->course_code)
            ->get(['student_number', 'course_class', 'lecturer_code'])
            ->filter(fn (StudentCourse $course) => WeeklyRoomScheduleNormalizer::courseKey($course->course_class ?? '') === $classKey);
    }
}
