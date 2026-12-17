<?php

namespace App\Http\Controllers;

use App\Models\ExamPeriod;
use App\Models\ExamPublishedSession;
use App\Services\SidangTaStudentContext;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExamStudentController extends Controller
{
    public function index(Request $request, string $type, SidangTaStudentContext $identity): View
    {
        $period = ExamPeriod::visibleToStudents()->where('type', $type)->with('academicPeriod')->firstOrFail();
        try {
            $student = $identity->studentFor($request->user());
        } catch (ValidationException) {
            abort(403, 'Akun belum terhubung dengan satu data mahasiswa yang valid.');
        }

        $sessions = ExamPublishedSession::visibleToStudents()->where('exam_period_id', $period->id)
            ->whereExists(fn ($participants) => $participants->select('exam_published_participants.exam_published_session_id')
                ->from('exam_published_participants')
                ->whereColumn('exam_published_participants.exam_published_session_id', 'exam_published_sessions.id')
                ->where('exam_published_participants.student_number', $student->student_number))
            ->orderBy('starts_at')->orderBy('id')->paginate(20);

        return view('exams.student.index', [
            'title' => ExamPeriod::LABELS[$type], 'period' => $period, 'sessions' => $sessions,
        ]);
    }
}
