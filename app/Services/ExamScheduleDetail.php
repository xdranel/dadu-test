<?php

namespace App\Services;

use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\ExamProctorNote;
use App\Models\Student;
use App\Models\StudentCourse;
use Illuminate\Http\Request;

class ExamScheduleDetail
{
    public function data(Request $request, ExamPeriod $period, ExamClassSchedule $schedule): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ], ['q.*' => 'Pencarian peserta maksimal 100 karakter.']);
        $search = trim($filters['q'] ?? '');

        $enrolled = StudentCourse::where('academic_period_id', $period->academic_period_id)
            ->where('course_code', $schedule->course_code)
            ->where('course_class', $schedule->course_class)
            ->select('student_number');
        $participants = Student::whereIn('student_number', $enrolled)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('student_number', '%'.$search.'%')->orWhereLike('name', '%'.$search.'%')))
            ->orderBy('student_number')->paginate(20, ['student_number', 'name'])->withQueryString();

        $assessment = $schedule->assessmentData();
        $links = [];
        foreach (['question_url' => 'Soal Ujian', 'answer_url' => 'Lembar Jawaban Custom'] as $field => $label) {
            $url = $assessment[$field] ?? null;
            if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL)) {
                $parts = parse_url($url);
                if (($parts['scheme'] ?? '') === 'https' && ! isset($parts['user'])
                    && in_array(strtolower($parts['host'] ?? ''), ['drive.google.com', 'docs.google.com'], true)) {
                    $links[$label] = $url;
                }
            }
        }

        $schedule->load('activeRoomBookings.room', 'activeRoomBookings.examProctor.user');
        $proctorNotes = ExamProctorNote::whereHas('booking', fn ($query) => $query
            ->where('booking_origin', 'exam')->where('exam_class_schedule_id', $schedule->id))
            ->with(['student', 'booking.room'])->latest('id')->get();

        return compact('period', 'schedule', 'search', 'participants', 'assessment', 'links', 'proctorNotes');
    }
}
