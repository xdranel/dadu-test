<?php

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Room;
use App\Models\RoomBookingRequest;
use App\Models\RoomWeeklyPattern;
use App\Models\Student;
use App\Models\StudentCourse;
use App\Models\User;
use App\Services\RoomAvailabilityService;
use App\Services\RoomBookingTransitionService;
use Spatie\Permission\Models\Role;

it('assigns split rooms over teaching without double-booking and releases all rooms together', function () {
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil', 'start_date' => '2026-08-01',
        'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $period = ExamPeriod::create([
        'academic_period_id' => $semester->id, 'type' => 'uts',
        'plotting_starts_at' => '2026-09-01 08:00', 'plotting_ends_at' => '2026-09-29 17:00',
        'exam_starts_at' => '2026-10-01 08:00', 'exam_ends_at' => '2026-10-06 17:00',
    ]);
    $draft = ExamClassSchedule::create([
        'exam_period_id' => $period->id, 'course_code' => 'EX201', 'course_class' => 'A',
        'proposed_starts_at' => '2026-10-02 08:00', 'proposed_ends_at' => '2026-10-02 09:30',
        'preview_participants' => 99, 'import_data' => [
            'method' => 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)',
            'split' => 'DIBAGI 2 (JIKA PESERTA KELAS > 30)',
            'room_1' => 'KTT 1.08',
        ],
    ]);
    foreach (['0121', '0120'] as $nim) {
        Student::create([
            'student_number' => $nim, 'name' => 'Mahasiswa Uji', 'academic_year' => 2024,
            'active_semester' => 4, 'study_program' => 'Informatika', 'status' => 'Aktif',
        ]);
        StudentCourse::create([
            'student_number' => $nim, 'course_code' => 'EX201', 'course_name' => 'Ujian',
            'course_class' => 'A', 'academic_year' => $semester->year, 'semester' => 4,
            'academic_period_id' => $semester->id,
        ]);
    }
    $actor = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $actor->assignRole(Role::findOrCreate('Akademik'));
    $lecturer = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $lecturer->assignRole(Role::findOrCreate('Pelaksana'));

    $makeRoom = fn ($code) => Room::create([
        'room_code' => $code, 'name' => $code, 'building' => 'A', 'label' => 'KELAS',
        'capacity' => 1, 'status' => 'Dapat Dipakai',
    ]);
    $explicit = $makeRoom('KTT1.08');
    $busy = $makeRoom('KTT1.01');
    $slot = ['usage_date' => '2026-10-02', 'start_time' => '08:00:00', 'end_time' => '09:30:00'];
    $weekly = RoomWeeklyPattern::create([
        'academic_period_id' => $semester->id, 'room_id' => $explicit->id, 'weekday' => 5,
        'start_time' => '08:00:00', 'end_time' => '09:30:00',
        'source_identity' => hash('sha256', 'uji-ruang'), 'reference_date' => '2026-09-25',
    ]);
    $ordinary = RoomBookingRequest::create([
        'user_id' => $actor->id, 'room_id' => $busy->id, 'type' => 'single', 'status' => 'pending',
        'start_date' => '2026-10-02', 'end_date' => '2026-10-02', 'start_time' => '08:00:00', 'end_time' => '09:30:00',
        'purpose' => 'Peminjaman ruang lain', 'participants' => 1,
    ]);
    $ordinary->occurrences()->create($slot);

    $assign = route('admin.exams.period.rooms.assign', ['uts', $draft]);
    $cancel = route('admin.exams.period.rooms.cancel', ['uts', $draft]);
    $this->actingAs($lecturer)->put($assign)->assertForbidden();
    $this->actingAs($actor)->put(route('admin.exams.period.rooms.assign', ['uas', $draft]))->assertNotFound();
    $this->put($assign)->assertSessionHasErrors('room_assignment');
    expect($draft->activeRoomBookings()->count())->toBe(0);

    $free = $makeRoom('KTT1.09');
    $this->put($assign)->assertRedirect(route('admin.exams.period.uts', ['academic_period_id' => $semester->id]));
    $bookings = $draft->activeRoomBookings()->get()->keyBy('exam_participant_group');
    expect($bookings)->toHaveCount(2)
        ->and($bookings['odd']->room_id)->toBe($explicit->id)
        ->and($bookings['even']->room_id)->toBe($free->id)
        ->and((int) $bookings['even']->participants)->toBe(1)
        ->and($bookings['odd']->occurrences()->count())->toBe(1)
        ->and($bookings['odd']->histories()->count())->toBe(1);

    $availability = app(RoomAvailabilityService::class);
    expect($availability->conflictingBookings([$weekly->toArray()], '2026-10-02', '2026-10-02'))->toBe([])
        ->and($availability->freeRooms(collect([$explicit, $free]), '2026-10-02', '08:00', '09:30', ignoreTeaching: true))->toBeEmpty();
    $this->put($assign)->assertSessionHasErrors('room_assignment');
    $this->get(route('admin.exams.period.uts'))->assertOk()->assertSee('Terjadwal')->assertSee('KTT1.09');

    $this->put(route('admin.exams.period.save', 'uts'), [
        'academic_period_id' => $semester->id, 'plotting_starts_at' => '2026-09-01T08:00',
        'plotting_ends_at' => '2026-09-29T17:00', 'exam_starts_at' => '2026-10-03T08:00',
        'exam_ends_at' => '2026-10-06T17:00',
    ])->assertSessionHasErrors('exam_ends_at');
    expect(fn () => app(RoomBookingTransitionService::class)->cancel($actor, $bookings['odd'], 'Batal'))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    $this->delete($cancel, ['reason' => 'Ujian dijadwalkan kembali'])->assertRedirect();
    expect($draft->activeRoomBookings()->count())->toBe(0)
        ->and($bookings['odd']->fresh()->status)->toBe('cancelled')
        ->and($bookings['even']->histories()->count())->toBe(2)
        ->and($ordinary->fresh()->status)->toBe('pending')
        ->and($availability->freeRooms(collect([$free]), '2026-10-02', '08:00', '09:30', ignoreTeaching: true))->toHaveCount(1);
});

function examPlacementContext(): array
{
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil', 'start_date' => '2026-08-01',
        'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $period = ExamPeriod::create([
        'academic_period_id' => $semester->id, 'type' => 'uts',
        'plotting_starts_at' => '2026-09-01 08:00', 'plotting_ends_at' => '2026-09-29 17:00',
        'exam_starts_at' => '2026-10-01 08:00', 'exam_ends_at' => '2026-10-06 17:00',
    ]);
    $admin = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $admin->assignRole(Role::findOrCreate('Akademik'));

    return [$semester, $period, $admin];
}

function examPlacementRoom(string $code, int $capacity = 20, string $status = 'Dapat Dipakai'): Room
{
    return Room::create([
        'room_code' => $code, 'name' => $code, 'building' => str_starts_with($code, 'B-CLS') ? 'TUS-GEDUNG B' : 'TUS-GEDUNG A',
        'label' => 'KELAS', 'capacity' => $capacity, 'status' => $status,
    ]);
}

function examPlacementDraft(AcademicPeriod $semester, ExamPeriod $period, string $code, array $programs, array $options = [],
    string $start = '09:30', string $end = '11:00'): ExamClassSchedule
{
    $schedule = ExamClassSchedule::create([
        'exam_period_id' => $period->id, 'course_code' => $code, 'course_class' => 'A',
        'proposed_starts_at' => '2026-10-02 '.$start, 'proposed_ends_at' => '2026-10-02 '.$end,
        'preview_participants' => count($programs),
        'import_data' => $options + ['method' => 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)'],
    ]);
    foreach ($programs as $nim => $program) {
        Student::firstOrCreate(['student_number' => $nim], [
            'name' => 'Mahasiswa Uji', 'academic_year' => 2024, 'active_semester' => 4, 'study_program' => $program, 'status' => 'Aktif',
        ]);
        StudentCourse::create([
            'student_number' => $nim, 'course_code' => $code, 'course_name' => 'Ujian', 'course_class' => 'A',
            'academic_year' => $semester->year, 'semester' => 4, 'academic_period_id' => $semester->id,
        ]);
    }

    return $schedule;
}

it('keeps same-program exams nearby, opens both A wings before upper floors, and uses B last', function () {
    [$semester, $period, $admin] = examPlacementContext();
    $this->actingAs($admin);
    $a1same = examPlacementRoom('KTT1.08');
    $a1other = examPlacementRoom('KTT1.07');
    $a1near = examPlacementRoom('KTT1.09');
    $a1left = examPlacementRoom('KTT1.16');
    $a2 = examPlacementRoom('KTT2.02');
    $b1 = examPlacementRoom('B-CLS-101');
    examPlacementRoom('KTT1.02', status: 'Tidak Dapat Dipakai');

    $assign = function (ExamClassSchedule $schedule, ?array $overrides = []): void {
        $this->put(route('admin.exams.period.rooms.assign', ['uts', $schedule]), $overrides)
            ->assertSessionHasNoErrors()->assertRedirect();
    };
    $first = examPlacementDraft($semester, $period, 'EXA01', ['0001' => 'S1 Informatika - Kampus Surabaya'],
        ['room_1' => 'KTT1.08'], '08:00', '09:30');
    $different = examPlacementDraft($semester, $period, 'EXA02', ['0002' => 'Sains Data'],
        ['room_1' => 'KTT1.07'], '08:00', '09:30');
    $assign($first);
    $assign($different);

    foreach ([$a1same, $a1near, $a1left, $a2, $b1] as $index => $expected) {
        $draft = examPlacementDraft($semester, $period, 'EXA1'.$index, ['0003' => 'Informatika']);
        $assign($draft);
        $booking = $draft->activeRoomBookings()->sole();
        expect($booking->room_id)->toBe($expected->id)
            ->and($booking->start_time)->toBe('09:30:00');
    }

    $remaining = examPlacementDraft($semester, $period, 'EXA99', ['0003' => 'Informatika']);
    $url = route('admin.exams.period.rooms.assign', ['uts', $remaining]);
    $this->put($url)->assertSessionHasErrors('room_assignment');
    expect($remaining->activeRoomBookings()->exists())->toBeFalse();
    $assign($remaining, ['room_1_id' => $a1other->id]);
    expect($remaining->activeRoomBookings()->sole()->room_id)->toBe($a1other->id);
});

it('uses the full KRS program set and fits both split groups in adjacent rooms before creating bookings', function () {
    [$semester, $period, $admin] = examPlacementContext();
    $this->actingAs($admin);
    $a1used = examPlacementRoom('KTT1.02', 10);
    $a1large = examPlacementRoom('KTT1.08', 10);
    $a1small = examPlacementRoom('KTT1.09', 1);
    $a2small = examPlacementRoom('KTT2.02', 2);
    $a2large = examPlacementRoom('KTT2.03', 4);
    examPlacementRoom('B-CLS-101');
    examPlacementRoom('B-CLS-102');

    $previous = examPlacementDraft($semester, $period, 'EXM01', ['0001' => 'Informatika'], ['room_1' => 'KTT1.02'], '08:00', '09:30');
    $this->put(route('admin.exams.period.rooms.assign', ['uts', $previous]))->assertSessionHasNoErrors()->assertRedirect();
    $mixed = examPlacementDraft($semester, $period, 'EXM02', ['0003' => 'Informatika', '0004' => 'Sains Data'],
        ['program' => 'Informatika'], '09:30', '10:30');
    $this->put(route('admin.exams.period.rooms.assign', ['uts', $mixed]))->assertSessionHasNoErrors()->assertRedirect();
    expect($mixed->activeRoomBookings()->sole()->room_id)->toBe($a1large->id);

    $split = examPlacementDraft($semester, $period, 'EXM03', [
        '0011' => 'Informatika', '0013' => 'Informatika', '0015' => 'Informatika',
        '0012' => 'Sains Data', '0014' => 'Sains Data',
    ], ['split' => 'DIBAGI 2 (JIKA PESERTA > 30)'], '11:00', '12:00');
    $this->put(route('admin.exams.period.rooms.assign', ['uts', $split]))->assertSessionHasNoErrors()->assertRedirect();
    $rooms = $split->activeRoomBookings()->pluck('room_id', 'exam_participant_group');
    expect($rooms['odd'])->toBe($a2large->id)->and($rooms['even'])->toBe($a2small->id);

    $explicit = examPlacementDraft($semester, $period, 'EXM04', ['0011' => 'Informatika', '0012' => 'Sains Data'],
        ['split' => 'DIBAGI 2 (JIKA PESERTA > 30)', 'room_1' => $a1used->room_code], '12:00', '13:00');
    $url = route('admin.exams.period.rooms.assign', ['uts', $explicit]);
    $this->put($url)->assertSessionHasErrors('room_assignment');
    expect($explicit->activeRoomBookings()->exists())->toBeFalse();
    $this->put($url, ['room_2_id' => $a1small->id])->assertSessionHasNoErrors()->assertRedirect();
    expect($explicit->activeRoomBookings()->pluck('room_id', 'exam_participant_group')->all())
        ->toBe(['odd' => $a1used->id, 'even' => $a1small->id]);
});
