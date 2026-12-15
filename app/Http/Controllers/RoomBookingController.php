<?php

namespace App\Http\Controllers;

use App\Models\AcademicPeriod;
use App\Models\Room;
use App\Models\RoomBookingHistory;
use App\Models\RoomBookingRequest as Booking;
use App\Models\RoomScheduleSource;
use App\Models\User;
use App\Services\RoomAvailabilityService;
use App\Services\RoomBookingTransitionService;
use App\Support\RoomBookingAccess;
use App\Support\RoomBookingIdentity;
use App\Support\RoomBookingSchedule;
use App\Support\RoomFloorPlan;
use App\Support\RoomTimeWindows;
use App\Support\WeeklyRoomScheduleNormalizer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoomBookingController extends Controller
{
    private const REVIEW_FILTER_RULES = [
        'room_code' => ['nullable', 'string', 'max:50'],
        'date' => ['nullable', 'date_format:Y-m-d'],
        'status' => ['nullable', 'in:pending,rejected,approved'],
    ];

    private function isReviewer(User $user): bool
    {
        return $user->hasRole('Akademik') || $user->can('room_booking_review');
    }

    private function isBookingEditor(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'Admin', 'Akademik', 'superadmin', 'Superadmin']) && $this->isReviewer($user);
    }

    private function canBorrow(User $user): bool
    {
        return RoomBookingAccess::canBorrow($user);
    }

    private function hasSuccessfulImport(): bool
    {
        return RoomScheduleSource::where('is_complete', true)->exists();
    }

    private function ensureActiveSemester(RoomBookingSchedule $schedule): void
    {
        if ($schedule->mode !== RoomBookingSchedule::CONSECUTIVE) {
            return;
        }

        $activePeriod = AcademicPeriod::current();
        if ($activePeriod && $activePeriod->start_date && $activePeriod->end_date) {
            $periodStart = $activePeriod->start_date->toDateString();
            $periodEnd = $activePeriod->end_date->toDateString();
            if ($schedule->firstDate() < $periodStart || $schedule->lastDate() > $periodEnd) {
                throw ValidationException::withMessages([
                    'start_at' => "Peminjaman berurutan hanya dapat diajukan dalam rentang semester aktif ({$activePeriod->label}: {$periodStart} s.d. {$periodEnd}).",
                ]);
            }
        }
    }

    private function ensureScheduleCoverage(RoomAvailabilityService $availability, RoomBookingSchedule $schedule): void
    {
        $missing = $availability->missingCoverageDates($schedule->dates);
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'availability' => 'Sumber jadwal semester belum lengkap untuk tanggal '.$missing[0].'. Periksa sinkronisasi jadwal untuk tanggal yang dipilih.',
            ]);
        }
    }

    private function computeFreeSlots(array $bookedSlots, int $windowStartMin = 390, int $windowEndMin = 1290, int $minGapMin = 60): array
    {
        $intervals = [];
        foreach ($bookedSlots as $slot) {
            $from = is_array($slot) ? ($slot['start'] ?? $slot[0] ?? null) : null;
            $to = is_array($slot) ? ($slot['end'] ?? $slot[1] ?? null) : null;
            if (! $from || ! $to) {
                continue;
            }
            $clippedStart = max(RoomTimeWindows::minutes($from), $windowStartMin);
            $clippedEnd = min(RoomTimeWindows::minutes($to, true), $windowEndMin);
            if ($clippedStart < $clippedEnd) {
                $intervals[] = [$clippedStart, $clippedEnd];
            }
        }

        usort($intervals, fn ($a, $b) => $a[0] <=> $b[0]);

        $merged = [];
        foreach ($intervals as [$s, $e]) {
            if (empty($merged)) {
                $merged[] = [$s, $e];
            } else {
                $last = count($merged) - 1;
                if ($s <= $merged[$last][1]) {
                    $merged[$last][1] = max($merged[$last][1], $e);
                } else {
                    $merged[] = [$s, $e];
                }
            }
        }

        $freeSlots = [];
        $cursor = $windowStartMin;
        foreach ($merged as [$s, $e]) {
            if ($s - $cursor >= $minGapMin) {
                $freeSlots[] = [
                    'start' => sprintf('%02d:%02d', intdiv($cursor, 60), $cursor % 60),
                    'end' => sprintf('%02d:%02d', intdiv($s, 60), $s % 60),
                ];
            }
            $cursor = max($cursor, $e);
        }
        if ($windowEndMin - $cursor >= $minGapMin) {
            $freeSlots[] = [
                'start' => sprintf('%02d:%02d', intdiv($cursor, 60), $cursor % 60),
                'end' => sprintf('%02d:%02d', intdiv($windowEndMin, 60), $windowEndMin % 60),
            ];
        }

        return $freeSlots;
    }

    private function hasFreeHour(array $intervals): bool
    {
        return RoomTimeWindows::firstFit($intervals, [['start' => 390, 'end' => 1290]], 60) !== null;
    }

    private function availabilityCalendar(array $busy, array $missingDates, iterable $rooms): array
    {
        $calendar = [];
        foreach ($busy as $date => $byRoom) {
            if (in_array($date, $missingDates, true)) {
                $calendar[$date] = 'unknown';

                continue;
            }
            $available = false;
            foreach ($rooms as $room) {
                if ($this->hasFreeHour($byRoom[$room->id] ?? [])) {
                    $available = true;
                    break;
                }
            }
            $calendar[$date] = $available ? 'available' : 'unavailable';
        }

        return $calendar;
    }

    public function index(Request $request)
    {
        $user = $request->user();
        if ($this->isReviewer($user) && ! $this->canBorrow($user)) {
            return redirect()->route('admin.room-bookings.review');
        }

        abort_unless(RoomBookingAccess::canUse($user, 'room_booking_read'), 403);

        $filters = $request->validate([
            ...self::REVIEW_FILTER_RULES,
            'status' => ['nullable', 'in:pending,rejected,approved,cancelled'],
        ], [
            'room_code.string' => 'Kode ruangan harus berupa teks.',
            'room_code.max' => 'Kode ruangan maksimal 50 karakter.',
            'date.date_format' => 'Tanggal penggunaan tidak valid.',
            'status.in' => 'Status peminjaman tidak valid.',
        ]);
        $owned = Booking::with(['room', 'occurrences'])->where('user_id', $user->id);
        $bookings = $this->filterBookings($owned, $filters)->latest()->orderByDesc('id')->paginate(15)->appends($filters);

        return view('room-bookings.index', compact('bookings', 'filters'));
    }

    public function dashboard(Request $request)
    {
        $user = $request->user();
        if ($this->isReviewer($user) && ! $this->canBorrow($user)) {
            return redirect()->route('admin.room-bookings.review');
        }

        abort_unless(RoomBookingAccess::canUse($user, 'room_booking_read'), 403);
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m,Y-m-d'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:50'],
            'building' => ['nullable', 'string', 'max:100'],
            'floor' => ['nullable', Rule::in(['1', '2'])],
        ]);
        $today = now('Asia/Jakarta')->toDateString();
        $requestedDate = $filters['date'] ?? null;
        $monthKey = substr($filters['month'] ?? $requestedDate ?? $today, 0, 7);
        $month = Carbon::createFromFormat('!Y-m', $monthKey, 'Asia/Jakarta');
        $selectedDate = match (true) {
            $requestedDate !== null && str_starts_with($requestedDate, $monthKey.'-') => $requestedDate,
            str_starts_with($today, $monthKey.'-') => $today,
            default => $month->toDateString(),
        };

        $start = $month->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();
        $availability = app(RoomAvailabilityService::class);
        $busy = $availability->forRange($start, $end);
        $missingDates = $availability->coverage($start, $end)['missing_dates'];
        $plans = collect(RoomFloorPlan::arrange(Room::where('label', Room::LABEL_CLASSROOM)->get()));
        $rooms = $plans->flatMap(fn (array $plan) => array_column($plan['tiles'], 'room'));
        $calendar = $this->availabilityCalendar($busy, $missingDates, $rooms->filter(fn (Room $room) => $room->isBookableClassroom()));
        $buildings = $rooms->pluck('building')->filter()->unique()->sort()->values();
        $floors = $plans->pluck('floor')->unique()->sort()->values();

        $roomFilters = array_filter($request->only('search', 'building', 'floor'), fn ($value) => filled($value));
        $roomKey = WeeklyRoomScheduleNormalizer::roomKey(...);
        $search = $roomKey($roomFilters['search'] ?? '');
        $plans = $plans->filter(fn (array $plan) => ! isset($roomFilters['floor']) || $plan['floor'] === (string) $roomFilters['floor'])
            ->map(function (array $plan) use ($roomFilters, $roomKey, $search) {
                $plan['tiles'] = array_filter($plan['tiles'], fn (array $tile) => str_contains($roomKey($tile['room']->room_code), $search)
                    && (! isset($roomFilters['building']) || $tile['room']->building === $roomFilters['building']));

                return $plan;
            })->filter(fn (array $plan) => $plan['tiles'] !== []);
        $booked = $this->bookingsOnDate($selectedDate)->distinct()->pluck('req.room_id')->flip();
        $sourceReady = ! in_array($selectedDate, $missingDates, true);
        $roomStates = $rooms->mapWithKeys(fn (Room $room) => [$room->id => match (true) {
            ! $room->isBookableClassroom() => 'inactive',
            $sourceReady && ! $this->hasFreeHour($busy[$selectedDate][$room->id] ?? []) => 'full',
            $booked->has($room->id) => 'booked',
            isset($busy[$selectedDate][$room->id]) => 'teaching',
            ! $sourceReady => 'unknown',
            default => 'available',
        }]);

        return view('room-bookings.dashboard', compact(
            'calendar', 'month', 'selectedDate', 'today', 'roomFilters', 'buildings', 'floors', 'plans', 'roomStates',
        ));
    }

    public function create(Request $request)
    {
        abort_unless(RoomBookingAccess::canUse($request->user(), 'room_booking_create'), 403);
        $rooms = Room::bookableClassrooms()->orderBy('name')->get();
        $hasImported = $this->hasSuccessfulImport();

        return view('room-bookings.create', compact('rooms', 'hasImported'));
    }

    public function checkAvailability(Request $request, RoomAvailabilityService $availability)
    {
        abort_unless(RoomBookingAccess::canUse($request->user(), 'room_booking_create'), 403);
        if (! $this->hasSuccessfulImport()) {
            return response()->json(['message' => 'Jadwal iGracias belum disinkronisasi.'], 422);
        }
        $input = $request->validate(RoomBookingSchedule::rules(), RoomBookingSchedule::messages());
        $schedule = RoomBookingSchedule::fromValidated($input);
        $this->ensureActiveSemester($schedule);
        $this->ensureScheduleCoverage($availability, $schedule);

        $rooms = Room::bookableClassrooms()->orderBy('name')->get();
        $busy = $availability->forRange($schedule->firstDate(), $schedule->lastDate());
        $available = $rooms->filter(fn ($room) => $schedule->firstConflict($busy, $room->id) === null)
            ->values()->map(fn ($room) => ['id' => $room->id, 'name' => $room->name, 'code' => $room->room_code, 'building' => $room->building, 'capacity' => $room->capacity]);

        return response()->json(['rooms' => $available, 'dates' => $schedule->dates]);
    }

    public function checkEditAvailability(Request $request, Booking $booking, RoomAvailabilityService $availability): JsonResponse
    {
        abort_unless($this->isBookingEditor($request->user()), 403);
        $this->ensureEditableOrdinaryBooking($booking);
        if (! $this->hasSuccessfulImport()) {
            return response()->json(['message' => 'Jadwal iGracias belum disinkronisasi.'], 422);
        }

        $request->merge(['booking_mode' => $this->bookingMode($booking)]);
        $input = $request->validate(RoomBookingSchedule::rules(), RoomBookingSchedule::messages());
        $schedule = RoomBookingSchedule::fromValidated($input);
        $this->ensureEditableScheduleRules($schedule);
        $this->ensureActiveSemester($schedule);
        $this->ensureScheduleCoverage($availability, $schedule);

        $rooms = Room::bookableClassrooms()->orderBy('name')->get();
        $busy = $availability->rangeExcept($schedule->firstDate(), $schedule->lastDate(), $booking->id);
        $available = $rooms->filter(fn ($room) => $schedule->firstConflict($busy, $room->id) === null)
            ->values()->map(fn ($room) => ['id' => $room->id, 'name' => $room->name, 'code' => $room->room_code, 'building' => $room->building, 'capacity' => $room->capacity]);

        return response()->json(['rooms' => $available, 'dates' => $schedule->dates]);
    }

    public function store(Request $request, RoomAvailabilityService $availability)
    {
        abort_unless(RoomBookingAccess::canUse($request->user(), 'room_booking_create'), 403);
        if (! $this->hasSuccessfulImport()) {
            return back()->withInput()->withErrors([
                'availability' => 'Jadwal iGracias belum berhasil disinkronisasi. Pengajuan belum dapat dikirim.',
            ]);
        }

        $input = $request->validate(RoomBookingSchedule::rules() + [
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'purpose' => ['required', 'string', 'max:255'],
        ], RoomBookingSchedule::messages() + [
            'room_id.required' => 'Pilih ruangan yang tersedia.',
            'room_id.exists' => 'Ruangan yang dipilih tidak ditemukan.',
            'purpose.required' => 'Isi keperluan peminjaman.',
            'purpose.max' => 'Keperluan peminjaman maksimal 255 karakter.',
        ]);
        $schedule = RoomBookingSchedule::fromValidated($input);
        $data = [
            'type' => $schedule->mode === RoomBookingSchedule::RECURRING ? 'recurring' : 'single',
            'room_id' => $input['room_id'], 'start_date' => $schedule->firstDate(), 'end_date' => $schedule->lastDate(),
            'start_time' => $schedule->startTime, 'end_time' => $schedule->endTime,
            'purpose' => $input['purpose'], 'participants' => 0,
        ];

        DB::transaction(function () use ($data, $schedule, $request, $availability) {
            AcademicPeriod::orderBy('id')->lockForUpdate()->get();
            $this->ensureActiveSemester($schedule);
            $this->ensureScheduleCoverage($availability, $schedule);
            // Lock the room as the serialization point for all bookings and imports for it.
            $room = Room::query()->whereKey($data['room_id'])->lockForUpdate()->firstOrFail();
            abort_unless($room->isBookableClassroom(), 422, 'Peminjaman memerlukan ruang berlabel KELAS dan berstatus Dapat Dipakai.');

            $busy = $availability->forRange($data['start_date'], $data['end_date']);
            if ($date = $schedule->firstConflict($busy, $room->id)) {
                throw ValidationException::withMessages(['availability' => 'Pemakaian ruang bentrok pada '.$date]);
            }

            $booking = Booking::create($data + ['user_id' => $request->user()->id, 'status' => 'pending']);
            foreach ($schedule->dates as $date) {
                $booking->occurrences()->create([
                    'usage_date' => $date,
                    'start_time' => $data['start_time'],
                    'end_time' => $data['end_time'],
                ]);
            }
            RoomBookingHistory::create([
                'request_id' => $booking->id,
                'actor_id' => $request->user()->id,
                'from_status' => null,
                'to_status' => 'pending',
                'note' => 'Pengajuan dibuat',
            ]);
        });

        return redirect()->route('room-bookings.index')->with('success', 'Pengajuan berhasil dikirim dan menunggu persetujuan.');
    }

    public function cancel(Request $request, Booking $booking)
    {
        abort_unless($booking->user_id === $request->user()->id && RoomBookingAccess::canUse($request->user(), 'room_booking_update'), 403);
        abort_unless($booking->booking_origin === 'ordinary' && $booking->sidang_ta_registration_id === null, 403);
        abort_unless($booking->status === 'pending', 422, 'Hanya pengajuan yang menunggu persetujuan yang dapat dibatalkan.');
        app(RoomBookingTransitionService::class)->cancel($request->user(), $booking, 'Dibatalkan oleh peminjam', 'pending');

        return back()->with('success', 'Pengajuan dibatalkan.');
    }

    public function review(Request $request, RoomBookingIdentity $identity)
    {
        abort_unless($this->isReviewer($request->user()), 403);
        $filters = $request->validate(self::REVIEW_FILTER_RULES);
        $bookings = $this->reviewBookings($filters)->awaitingUse()->paginate(20)->appends($filters);

        return view('room-bookings.review', compact('bookings', 'identity', 'filters'));
    }

    public function reviewHistory(Request $request, RoomBookingIdentity $identity)
    {
        abort_unless($this->isReviewer($request->user()), 403);
        $filters = $request->validate(self::REVIEW_FILTER_RULES + [
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $current = now('Asia/Jakarta')->startOfMonth();
        $earliestDate = Booking::min('start_date');
        $periodStart = AcademicPeriod::current()?->start_date?->toDateString();
        $first = Carbon::parse(min($earliestDate ?? $current->toDateString(), $periodStart ?? $current->toDateString()), 'Asia/Jakarta')->startOfMonth();
        $months = [];
        for ($cursor = $current->copy(); $cursor->gte($first); $cursor->subMonthNoOverflow()) {
            $months[$cursor->format('Y-m')] = $cursor->locale('id')->translatedFormat('F Y');
        }
        $dateMonth = substr($filters['date'] ?? '', 0, 7);
        $month = $filters['month'] ?? (isset($months[$dateMonth]) ? $dateMonth : $current->format('Y-m'));
        abort_unless(isset($months[$month]), 404);
        $selected = Carbon::createFromFormat('!Y-m', $month, 'Asia/Jakarta');
        $bookings = $this->reviewBookings($filters)
            ->whereNot(fn ($query) => $query->awaitingUse())
            ->lastUseInMonth($selected->toDateString(), $selected->copy()->endOfMonth()->toDateString())
            ->paginate(20)->appends(['month' => $month] + $filters);

        return view('room-bookings.review', compact('bookings', 'identity', 'month', 'months', 'filters'));
    }

    public function reviewDetail(Request $request, Booking $booking, RoomBookingIdentity $identity)
    {
        abort_unless($this->isReviewer($request->user()), 403);
        $filters = $request->validate(self::REVIEW_FILTER_RULES + ['month' => ['nullable', 'date_format:Y-m']]);
        $booking->load(['room', 'user.unit', 'occurrences']);
        $canSeeHistory = ! $booking->sidang_ta_registration_id || $request->user()->can('review-sidang-ta');
        if ($canSeeHistory) {
            $booking->load(['histories' => fn ($query) => $query
                ->select('id', 'request_id', 'actor_id', 'from_status', 'to_status', 'note', 'created_at')
                ->orderByDesc('id')->with('actor:id,name')]);
        }
        $history = ! Booking::whereKey($booking->id)->awaitingUse()->exists();
        $canEditBooking = $this->isBookingEditor($request->user()) && $this->isEditableOrdinaryBooking($booking);

        return view('room-bookings.show', compact('booking', 'identity', 'history', 'canEditBooking', 'canSeeHistory', 'filters'));
    }

    public function edit(Request $request, Booking $booking)
    {
        abort_unless($this->isBookingEditor($request->user()), 403);
        $this->ensureEditableOrdinaryBooking($booking);
        $booking->load('occurrences');
        $occurrences = $booking->occurrences->filter(fn ($occurrence) => $this->occurrenceHasNotStarted($occurrence->usage_date->toDateString(), $occurrence->start_time))->values();
        $first = $occurrences->min('usage_date')?->toDateString() ?? today('Asia/Jakarta')->toDateString();
        $last = $occurrences->max('usage_date')?->toDateString() ?? $first;
        $weekdayValues = $occurrences->map(fn ($occurrence) => (string) $occurrence->usage_date->dayOfWeekIso)->unique()->values()->all();
        $mode = $this->bookingMode($booking);
        $startTime = substr($occurrences->first()?->start_time ?? $booking->start_time, 0, 5);
        $endTime = substr($occurrences->first()?->end_time ?? $booking->end_time, 0, 5);

        return view('room-bookings.edit', [
            'booking' => $booking,
            'rooms' => Room::bookableClassrooms()->orderBy('name')->get(),
            'initialStartDate' => $first,
            'initialEndDate' => $last,
            'initialStartTime' => $startTime,
            'initialEndTime' => $endTime,
            'initialMode' => $mode,
            'selectedWeekdays' => $weekdayValues,
            'todayDate' => now('Asia/Jakarta')->toDateString(),
            'weekdays' => [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'],
            'timeSlots' => collect(range(390, 1290, 30))->map(fn ($minute) => sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60)),
        ]);
    }

    public function update(Request $request, Booking $booking, RoomAvailabilityService $availability)
    {
        abort_unless($this->isBookingEditor($request->user()), 403);
        $this->ensureEditableOrdinaryBooking($booking);
        $request->merge(['booking_mode' => $this->bookingMode($booking)]);
        $input = $request->validate(RoomBookingSchedule::rules() + [
            'room_id' => ['required', 'integer', Rule::exists('rooms', 'id')],
            'purpose' => [...($booking->status === 'rejected' ? [] : ['sometimes']), 'required', 'string', 'max:255'],
            'edit_action' => ['nullable', 'in:save,approve'],
        ], RoomBookingSchedule::messages() + [
            'room_id.required' => 'Pilih ruangan yang tersedia.',
            'room_id.exists' => 'Ruangan yang dipilih tidak ditemukan.',
            'purpose.required' => 'Isi keperluan peminjaman.',
            'purpose.max' => 'Keperluan peminjaman maksimal 255 karakter.',
            'edit_action.in' => 'Aksi edit tidak valid.',
        ]);
        $approve = ($input['edit_action'] ?? 'save') === 'approve';
        abort_unless($approve === ($booking->status === 'rejected'), 409, 'Status pengajuan berubah. Buka ulang halaman peninjauan.');
        $schedule = RoomBookingSchedule::fromValidated($input);
        $this->ensureEditableScheduleRules($schedule);

        DB::transaction(function () use ($request, $booking, $input, $schedule, $availability, $approve) {
            AcademicPeriod::orderBy('id')->lockForUpdate()->get();
            $this->ensureActiveSemester($schedule);
            $this->ensureScheduleCoverage($availability, $schedule);
            $rooms = Room::whereIn('id', [$booking->room_id, $input['room_id']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $newRoom = $rooms->get($input['room_id']);
            abort_unless($newRoom?->isBookableClassroom(), 422, 'Peminjaman memerlukan ruang berlabel KELAS dan berstatus Dapat Dipakai.');
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === $booking->status && $locked->room_id === $booking->room_id, 409, 'Pengajuan berubah. Buka ulang halaman peninjauan.');
            $this->ensureEditableOrdinaryBooking($locked);
            $this->ensureEditableScheduleRules($schedule);
            $occurrences = $locked->occurrences()->orderBy('usage_date')->lockForUpdate()->get();
            // Previously rejected dates belong to the audit trail and must not become approved retroactively.
            $editableOccurrences = $approve ? $occurrences : $occurrences->filter(
                fn ($occurrence) => $this->occurrenceHasNotStarted($occurrence->usage_date->toDateString(), $occurrence->start_time),
            );
            $protectedDates = $occurrences->diff($editableOccurrences)->map(fn ($occurrence) => $occurrence->usage_date->toDateString())->all();
            if (array_intersect($schedule->dates, $protectedDates) !== []) {
                throw ValidationException::withMessages(['start_at' => 'Tanggal yang jadwalnya sudah dimulai tidak dapat dipilih kembali.']);
            }

            $busy = $availability->rangeExcept($schedule->firstDate(), $schedule->lastDate(), $locked->id);
            $conflictDate = $schedule->firstConflict($busy, (int) $input['room_id']);
            if ($conflictDate !== null) {
                throw ValidationException::withMessages(['availability' => 'Ruangan atau waktu bentrok pada '.$conflictDate.'. Pilih jadwal atau ruangan lain.']);
            }

            $before = $locked->getRawOriginal();
            $before['occurrences'] = $occurrences->map(fn ($occurrence) => $occurrence->getRawOriginal())->all();
            $existingByDate = $editableOccurrences->keyBy(fn ($occurrence) => $occurrence->usage_date->toDateString());
            $targetDates = array_fill_keys($schedule->dates, true);

            foreach ($editableOccurrences as $occurrence) {
                if (! isset($targetDates[$occurrence->usage_date->toDateString()])) {
                    $occurrence->delete();
                }
            }
            foreach ($schedule->dates as $date) {
                $occurrence = $existingByDate->get($date);
                if ($occurrence) {
                    $occurrence->update(['start_time' => $schedule->startTime, 'end_time' => $schedule->endTime]);
                } else {
                    $locked->occurrences()->create(['usage_date' => $date, 'start_time' => $schedule->startTime, 'end_time' => $schedule->endTime]);
                }
            }

            $locked->update([
                'room_id' => $input['room_id'],
                'type' => $schedule->mode === RoomBookingSchedule::RECURRING ? 'recurring' : 'single',
                'start_date' => $locked->occurrences()->min('usage_date'),
                'end_date' => $locked->occurrences()->max('usage_date'),
                'start_time' => $schedule->startTime,
                'end_time' => $schedule->endTime,
                'purpose' => $input['purpose'] ?? $locked->purpose,
            ] + ($approve ? ['status' => 'approved', 'admin_note' => null] : []));

            $after = $locked->fresh()->getRawOriginal();
            $after['occurrences'] = $locked->occurrences()->orderBy('usage_date')->get()->map(fn ($occurrence) => $occurrence->getRawOriginal())->all();
            RoomBookingHistory::create([
                'request_id' => $locked->id,
                'actor_id' => $request->user()->id,
                'from_status' => $before['status'],
                'to_status' => $locked->status,
                'note' => $approve ? 'Pengajuan yang ditolak diperbarui dan disetujui.' : 'Peminjaman diperbarui oleh admin.',
                'before_data' => $before,
                'after_data' => $after,
            ]);
        }, 3);

        return redirect()->route('admin.room-bookings.show', $booking)->with('success',
            $approve ? 'Pengajuan berhasil diperbarui dan disetujui.' : 'Peminjaman berhasil diperbarui.');
    }

    private function ensureEditableOrdinaryBooking(Booking $booking): void
    {
        abort_unless($booking->booking_origin === 'ordinary' && $booking->sidang_ta_registration_id === null, 403);
        abort_unless($this->isEditableOrdinaryBooking($booking), 422,
            'Hanya pengajuan yang ditolak atau disetujui dengan jadwal mendatang yang dapat diedit.');
    }

    private function isEditableOrdinaryBooking(Booking $booking): bool
    {
        return $booking->booking_origin === 'ordinary' && $booking->sidang_ta_registration_id === null
            && ($booking->status === 'rejected' || ($booking->status === 'approved'
                && $booking->occurrences->contains(fn ($occurrence) => $this->occurrenceHasNotStarted(
                    $occurrence->usage_date->toDateString(), $occurrence->start_time,
                ))));
    }

    private function bookingMode(Booking $booking): string
    {
        return $booking->type === 'recurring' ? RoomBookingSchedule::RECURRING : RoomBookingSchedule::CONSECUTIVE;
    }

    private function ensureEditableScheduleRules(RoomBookingSchedule $schedule): void
    {
        $start = RoomTimeWindows::minutes($schedule->startTime);
        $end = RoomTimeWindows::minutes($schedule->endTime, true);
        if (($start - 390) % 30 !== 0 || ($end - 390) % 30 !== 0) {
            throw ValidationException::withMessages(['end_time' => 'Pilih waktu dalam interval 30 menit seperti pada form pengajuan.']);
        }
        if ($end - $start < 60) {
            throw ValidationException::withMessages(['end_time' => 'Durasi peminjaman minimal 1 jam.']);
        }
        if (in_array(today('Asia/Jakarta')->toDateString(), $schedule->dates, true)
            && $schedule->startTime <= now('Asia/Jakarta')->format('H:i')) {
            throw ValidationException::withMessages(['start_at' => 'Jam mulai pada hari ini harus berada setelah waktu sekarang.']);
        }
    }

    private function occurrenceHasNotStarted(string $date, string $startTime): bool
    {
        $today = today('Asia/Jakarta')->toDateString();
        return $date > $today || ($date === $today && substr($startTime, 0, 8) > now('Asia/Jakarta')->format('H:i:s'));
    }

    private function reviewBookings(array $filters): EloquentBuilder
    {
        return $this->filterBookings(Booking::with(['room', 'user.unit'])->latest()->orderByDesc('id'), $filters);
    }

    private function filterBookings(EloquentBuilder $query, array $filters): EloquentBuilder
    {
        $query->when($filters['status'] ?? null, fn (EloquentBuilder $query, string $status) => $query->where('status', $status))
            ->when($filters['date'] ?? null, fn (EloquentBuilder $query, string $date) => $query
                ->whereHas('occurrences', fn (EloquentBuilder $occurrences) => $occurrences->whereDate('usage_date', $date)));
        $roomCode = $filters['room_code'] ?? '';
        if ($roomCode === '') {
            return $query;
        }

        $key = WeeklyRoomScheduleNormalizer::roomKey(...);
        $search = $key($roomCode);
        $rooms = $search === '' ? [] : Room::pluck('room_code', 'id')
            ->filter(fn (string $code) => str_contains($key($code), $search))->keys();

        return $query->whereIn('room_id', $rooms);
    }

    public function decide(Request $request, Booking $booking)
    {
        abort_unless($this->isReviewer($request->user()), 403);
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'note' => ['nullable', 'string', 'max:1000']]);
        app(RoomBookingTransitionService::class)->decide($request->user(), $booking, $data['decision'], $data['note'] ?? null);

        return back()->with('success', 'Status pengajuan diperbarui.');
    }

    public function adminCancel(Request $request, Booking $booking)
    {
        abort_unless($this->isReviewer($request->user()), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        abort_unless($booking->status === 'approved', 422, 'Hanya peminjaman yang disetujui yang dapat dibatalkan melalui aksi ini.');
        app(RoomBookingTransitionService::class)->cancel($request->user(), $booking, $data['reason'], 'approved');

        return back()->with('success', 'Peminjaman dibatalkan.');
    }

    public function adminCancelPending(Request $request, Booking $booking)
    {
        abort_unless($this->isReviewer($request->user()), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        app(RoomBookingTransitionService::class)->cancel($request->user(), $booking, $data['reason'], 'pending');

        return back()->with('success', 'Pengajuan dibatalkan.');
    }

    private function writeStatus(Booking $booking, string $status, User $actor, ?string $note): void
    {
        $from = $booking->status;
        $booking->update(['status' => $status, 'admin_note' => $note]);
        RoomBookingHistory::create([
            'request_id' => $booking->id,
            'actor_id' => $actor->id,
            'from_status' => $from,
            'to_status' => $status,
            'note' => $note,
        ]);
    }

    private function bookingsOnDate(string $date): Builder
    {
        return DB::table('room_booking_occurrences as o')
            ->join('room_booking_requests as req', 'req.id', '=', 'o.request_id')
            ->whereDate('o.usage_date', $date)
            ->whereIn('req.status', ['pending', 'approved']);
    }

    public function calendarDayDetail(Request $request, RoomBookingIdentity $identity): JsonResponse
    {
        if ($request->routeIs('room-bookings.calendar.detail')) {
            $user = $request->user();
            abort_unless(RoomBookingAccess::canUse($user, 'room_booking_read'), 403);
        }

        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'room_id' => ['nullable', 'integer', 'min:1']]);
        $date = $data['date'];
        $selectedRoom = isset($data['room_id']) ? Room::where('label', Room::LABEL_CLASSROOM)->findOrFail($data['room_id']) : null;

        // Jadwal iGracias pada tanggal tersebut
        $schedules = collect(app(RoomAvailabilityService::class)->teachingOccurrences($date, $selectedRoom?->id));

        // Peminjaman internal (pending / approved)
        $bookings = $this->bookingsOnDate($date)
            ->when($selectedRoom, fn ($query) => $query->where('req.room_id', $selectedRoom->id))
            ->join('rooms as r', 'r.id', '=', 'req.room_id')
            ->join('users as u', 'u.id', '=', 'req.user_id')
            ->leftJoin('units', 'units.id', '=', 'u.unit_id')
            ->orderBy('o.start_time')
            ->get([
                'r.id as room_id',
                'r.name as room_name',
                'r.room_code',
                'u.name as user_name',
                'u.email',
                'u.employee_id',
                'u.sso_staff_number',
                'units.name as unit_name',
                'o.start_time',
                'o.end_time',
                'req.purpose',
                'req.status',
            ]);

        $formattedBookings = [];
        foreach ($bookings as $b) {
            $lecturer = $identity->lecturer($b->email, $b->employee_id, $b->sso_staff_number, $b->user_name);
            $code = trim($lecturer?->lecturer_code ?? '');
            $code = $code !== '' && $code !== '-' ? $code : null;
            $formattedBookings[] = [
                'room_id' => $b->room_id,
                'room_name' => $b->room_name,
                'room_code' => $b->room_code,
                'user_name' => $lecturer ? $code : $b->user_name,
                'lecturer_code' => $code,
                'is_lecturer' => $lecturer !== null,
                'unit_name' => $lecturer ? null : $b->unit_name,
                'start_time' => substr($b->start_time, 0, 5),
                'end_time' => substr($b->end_time, 0, 5),
                'purpose' => $b->purpose,
                'status' => $b->status,
                'source' => 'internal',
            ];
        }

        $formattedSchedules = [];
        foreach ($schedules as $s) {
            $formattedSchedules[] = [
                'room_id' => $s->room_id,
                'room_name' => $s->room_name,
                'room_code' => $s->room_code,
                'user_name' => $s->lecturer_code ?: 'Dosen Perkuliahan',
                'lecturer_code' => $s->lecturer_code ?: '-',
                'program_study' => $identity->programForCode($s->lecturer_code),
                'start_time' => substr($s->start_time, 0, 5),
                'end_time' => substr($s->end_time, 0, 5),
                'purpose' => $s->description ?? 'Jadwal Perkuliahan',
                'status' => 'terjadwal',
                'source' => 'igracias',
            ];
        }

        // Kumpulkan semua slot terpakai per room
        $roomSlots = [];
        foreach ($schedules as $s) {
            $roomSlots[$s->room_id][] = ['start' => $s->start_time, 'end' => $s->end_time];
        }
        foreach ($bookings as $b) {
            $roomSlots[$b->room_id][] = ['start' => $b->start_time, 'end' => $b->end_time];
        }

        // Hitung slot yang masih tersedia (≥ 1 jam) per ruangan
        $sourceReady = app(RoomAvailabilityService::class)->coverage($date, $date)['ready'];
        $rooms = $sourceReady
            ? Room::bookableClassrooms()->when($selectedRoom, fn ($query) => $query->whereKey($selectedRoom->id))->orderBy('name')->get()
            : collect();
        $availableSlots = [];
        foreach ($rooms as $room) {
            $free = $this->computeFreeSlots($roomSlots[$room->id] ?? [], 390, 1290, 60);
            $availableSlots[] = [
                'room_id' => $room->id,
                'room_name' => $room->name,
                'room_code' => $room->room_code,
                'capacity' => $room->capacity,
                'building' => $room->building,
                'free_slots' => array_map(fn ($f) => "{$f['start']} - {$f['end']} WIB", $free),
            ];
        }

        return response()->json([
            'date' => $date,
            'source_ready' => $sourceReady,
            'schedules' => $formattedSchedules,
            'bookings' => $formattedBookings,
            'available_slots' => $availableSlots,
        ] + ($selectedRoom ? ['room' => $selectedRoom->only(['room_code', 'building', 'capacity', 'status'])] : []));
    }
}
