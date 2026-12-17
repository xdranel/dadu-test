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
