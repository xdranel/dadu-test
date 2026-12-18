<?php

namespace App\Http\Controllers;

use App\Models\ExamProctorProfile;
use App\Models\RoomBookingRequest;
use App\Services\ExamProctorAccess;
use App\Services\ExamProctorSession;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExamProctorScheduleController extends Controller
{
    public function index(Request $request, ExamProctorAccess $access, ExamProctorSession $sessions): View
    {
        abort_unless($request->user()->can('view-exam-proctor-schedule'), 403);
        $assignments = $access->ownAssignments($request->user());
        $bookings = RoomBookingRequest::whereIn('id', $assignments->select('room_booking_request_id'))
            ->with(['room', 'examClassSchedule.period', 'examProctor'])
            ->orderBy('start_date')->orderBy('start_time')->orderBy('id')->paginate(20);

        $profileBookings = $bookings->getCollection()->filter(fn (RoomBookingRequest $booking) =>
            in_array($booking->examProctor?->kind, ['student', 'staff'], true))
            ->unique('examClassSchedule.exam_period_id');
        $profiles = ExamProctorProfile::where('user_id', $request->user()->id)
            ->whereIn('exam_period_id', $profileBookings->pluck('examClassSchedule.exam_period_id'))
            ->get()->keyBy('exam_period_id');

        $lecturerNames = $sessions->lecturerNames($bookings->getCollection());

        return view('exams.proctor.index', compact('bookings', 'profileBookings', 'profiles', 'lecturerNames'));
    }
}
