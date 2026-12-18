<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ExamPeriod;
use App\Models\ExamProctorAssignment;
use App\Models\ExamProctorNote;
use App\Models\RoomBookingRequest;
use App\Models\User;
use App\Services\ExamProctorAccess;
use App\Services\ExamProctorIdentityPrint;
use App\Services\ExamProctorSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExamProctorController extends Controller
{
    public function index(Request $request, ExamProctorIdentityPrint $identities, ExamProctorSession $sessions): View
    {
        $filters = $request->validate([
            'academic_period_id' => ['nullable', 'integer', 'exists:academic_periods,id'],
            'type' => ['nullable', Rule::in(array_keys(ExamPeriod::LABELS))],
        ], [
            'academic_period_id.*' => 'Pilih semester akademik yang tersedia.',
            'type.*' => 'Pilih jenis ujian yang tersedia.',
        ]);
        $semesters = AcademicPeriod::latestPeriod()->get();
        $semester = isset($filters['academic_period_id'])
            ? $semesters->firstWhere('id', $filters['academic_period_id'])
            : $semesters->firstWhere('is_active', true);
        $type = $filters['type'] ?? null;
        $bookings = $semester ? RoomBookingRequest::activeExamRooms()
            ->whereHas('examClassSchedule.period', fn (Builder $query) => $query->where('academic_period_id', $semester->id)
                ->when($type, fn (Builder $query) => $query->where('type', $type)))
            ->with(['room', 'examClassSchedule.period', 'examProctor.user'])
            ->orderBy('start_date')->orderBy('start_time')->orderBy('id')->paginate(20)->withQueryString() : null;

        $printPeriod = $type && $semester && $request->user()->can('exams_print_identities')
            ? ExamPeriod::where('academic_period_id', $semester->id)->where('type', $type)->first() : null;
        $eligible = $printPeriod ? $bookings->getCollection()->filter(fn (RoomBookingRequest $booking) =>
            $booking->examProctor?->user && in_array($booking->examProctor->kind, ['student', 'staff'], true)) : collect();
        $profiles = $printPeriod ? $identities->profiles($printPeriod, $eligible->pluck('examProctor')) : collect();
        $printable = $eligible->mapWithKeys(fn (RoomBookingRequest $booking) => [
            $booking->id => $profiles->get($booking->examProctor->user_id)?->kind === $booking->examProctor->kind,
        ]);

        $lecturerNames = $sessions->lecturerNames($bookings?->getCollection() ?? collect());

        return view('exams.admin.proctors', compact('semesters', 'semester', 'type', 'bookings', 'printPeriod', 'printable', 'lecturerNames'));
    }

    public function show(Request $request, RoomBookingRequest $booking, ExamProctorSession $sessions, ExamProctorIdentityPrint $identities): Response
    {
        abort_unless(RoomBookingRequest::activeExamRooms()->whereKey($booking->id)->exists(), 404);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']], [
            'q.*' => 'Pencarian peserta maksimal 100 karakter.',
        ]);
        $search = trim($filters['q'] ?? '');
        $booking->load('room', 'examClassSchedule.period', 'examProctor.user');
        $schedule = $booking->examClassSchedule;
        $period = $schedule->period;
        $type = $period->type;
        $assessment = $schedule->assessmentData();
        $lecturers = $sessions->lecturerNames(collect([$booking]))->get($schedule->id);
        $roster = $sessions->participants($booking);
        $participantCount = $roster->count();
        $term = mb_strtolower($search);
        $participants = $term === '' ? $roster : $roster->filter(fn (array $person) =>
            str_contains($person['nim'], $term) || str_contains(mb_strtolower($person['name']), $term));
        $proctorNotes = ExamProctorNote::where('room_booking_request_id', $booking->id)->with('student')
            ->latest('id')->get()->each(fn (ExamProctorNote $note) => $note->setRelation('booking', $booking));
        $canEditSlot = $request->user()->can('exams_update');
        $assignment = $booking->examProctor;
        $canPrintIdentity = $request->user()->can('exams_print_identities') && $assignment?->user
            && in_array($assignment->kind, ['student', 'staff'], true);
        $profile = $canPrintIdentity ? $identities->profiles($period, collect([$assignment]))->get($assignment->user_id) : null;
        $identityUploaded = $profile !== null && $profile->kind === $assignment->kind;

        return response()->view('exams.admin.proctor-show', compact(
            'booking', 'schedule', 'period', 'type', 'assessment', 'lecturers', 'participants', 'participantCount',
            'search', 'proctorNotes', 'canEditSlot', 'assignment', 'canPrintIdentity', 'identityUploaded',
        ), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function candidates(Request $request, ExamProctorAccess $access): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:80']], [
            'q.*' => 'Masukkan 2 sampai 80 karakter untuk mencari pengawas.',
        ]);
        $term = trim($data['q']);
        if (mb_strlen($term) < 2 || ! preg_match('/[\pL\pN]/u', $term)) {
            return response()->json([]);
        }
        $pattern = '%'.$term.'%';
        $candidates = User::where('status', 'active')
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', ['mahasiswa', 'Pelaksana']))
            ->where(fn (Builder $query) => $query->whereLike('name', $pattern)->orWhereLike('username', $pattern)
                ->orWhereLike('employee_id', $pattern)->orWhereLike('sso_staff_number', $pattern)
                ->orWhereExists(fn ($query) => $query->select('lecturers.id')->from('lecturers')
                    ->whereLike('lecturers.lecturer_code', $pattern)
                    ->where(fn ($query) => $query
                        ->where(fn ($query) => $query->whereNotNull('users.email_verified_at')
                            ->whereRaw('LOWER(TRIM(lecturers.email_domain)) = LOWER(TRIM(users.email))'))
                        ->orWhere(fn ($query) => $query->where('users.auth_source', 'sso')
                            ->whereRaw('LOWER(TRIM(lecturers.nip_ypt)) = LOWER(TRIM(users.sso_staff_number))')))))
            ->with('roles')->orderBy('name')->orderBy('id')->limit(50)->get()
            ->map(function (User $user) use ($access): ?array {
                $profile = $access->candidate($user);

                return $profile ? [
                    'id' => $user->id,
                    'label' => $user->name.' · '.$profile['code'].' · '.ExamProctorAssignment::LABELS[$profile['kind']],
                ] : null;
            })->filter()->take(12)->values();

        return response()->json($candidates);
    }

    public function assign(Request $request, RoomBookingRequest $booking, ExamProctorAccess $access): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['present', 'nullable', 'integer', 'exists:users,id'],
        ], ['user_id.*' => 'Pilih satu pengawas dari hasil pencarian.']);

        DB::transaction(function () use ($booking, $data, $access): void {
            AcademicPeriod::orderBy('id')->lockForUpdate()->get();
            $room = RoomBookingRequest::activeExamRooms()->lockForUpdate()->findOrFail($booking->id);
            if ($data['user_id'] === null) {
                $room->examProctor()->delete();
                return;
            }

            $user = User::whereKey($data['user_id'])->lockForUpdate()->firstOrFail();
            $candidate = $access->candidate($user);
            if ($candidate === null) {
                throw ValidationException::withMessages(['user_id' => 'Akun belum memenuhi syarat sebagai pengawas.']);
            }

            $collision = ExamProctorAssignment::where('user_id', $user->id)
                ->where('room_booking_request_id', '!=', $room->id)
                ->whereHas('booking', fn (Builder $query) => $query->activeExamRooms()
                    ->whereDate('start_date', $room->start_date->toDateString())
                    ->where('start_time', '<', $room->end_time)->where('end_time', '>', $room->start_time))->exists();
            if ($collision) {
                throw ValidationException::withMessages(['user_id' => 'Pengawas sudah bertugas di ruang lain pada waktu tersebut.']);
            }

            $room->examProctor()->updateOrCreate([], ['user_id' => $user->id, 'kind' => $candidate['kind']]);
        }, 3);

        return back()->with('success', $data['user_id'] === null ? 'Penugasan pengawas dilepas.' : 'Pengawas ujian ditetapkan.');
    }
}
