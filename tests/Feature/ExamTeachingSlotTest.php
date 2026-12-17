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
use App\Services\RoomScheduleImportService;
use Spatie\Permission\Models\Role;

it('books a unique teaching slot by semester, course and class after syncing iGracias', function () {
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil', 'start_date' => '2026-08-01',
        'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $period = ExamPeriod::create([
        'academic_period_id' => $semester->id, 'type' => 'uts', 'plotting_starts_at' => '2026-09-01 08:00',
        'plotting_ends_at' => '2026-09-29 17:00', 'exam_starts_at' => '2026-10-01 08:00',
        'exam_ends_at' => '2026-10-13 17:00',
    ]);
    $draft = ExamClassSchedule::create([
        'exam_period_id' => $period->id, 'course_code' => 'EX401', 'course_class' => 'KELAS A',
        'course_name' => 'Ujian Berdasarkan Jadwal Kuliah', 'preview_participants' => 1, 'import_data' => [
            'assessment' => 'MENGERJAKAN SOAL UJIAN', 'method' => 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)',
            'timing' => 'SESUAI JADWAL PERKULIAHAN',
        ],
    ]);
    Student::create([
        'student_number' => '12001', 'name' => 'Mahasiswa Uji', 'academic_year' => 2024,
        'active_semester' => 4, 'study_program' => 'Informatika', 'status' => 'Aktif',
    ]);
    StudentCourse::create([
        'student_number' => '12001', 'course_code' => $draft->course_code, 'course_name' => $draft->course_name,
        'course_class' => $draft->course_class, 'academic_year' => $semester->year, 'semester' => 4,
        'academic_period_id' => $semester->id,
    ]);
    $actor = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $actor->assignRole(Role::findOrCreate('Akademik'));
    $makeRoom = fn ($code) => Room::create([
        'room_code' => $code, 'name' => $code, 'building' => 'A', 'label' => 'KELAS',
        'capacity' => 30, 'status' => 'Dapat Dipakai',
    ]);
    $correct = $makeRoom('KTT1.08');
    $other = $makeRoom('KTT1.02');

    $assign = route('admin.exams.period.rooms.assign', ['uts', $draft]);
    $this->actingAs($actor)->get(route('admin.exams.period.uts'))->assertOk()->assertSee('Tetapkan Ruang');
    $this->put($assign)->assertSessionHasErrors('room_assignment');

    $row = [
        'periode' => '2627/1', 'hari' => 'JUMAT', 'tanggal' => '25-09-2026',
        'ruangan' => $correct->room_code, 'jam_mulai' => '09:00:00', 'jam_selesai' => '10:30:00',
        'jenis_jadwal' => 'TETAP', 'kode_dosen' => 'ABC', 'nama_mk' => 'Mata kuliah',
        'kode_mk' => ' ex401 ', 'kelas' => ' Kelas   A ',
    ];
    $payload = [
        'source' => 'iGracias', 'total' => 3, 'selected_menus' => ['jadwal_perkuliahan'],
        'filter_jadwal_perkuliahan' => ['schoolYear' => '2627/1', 'studyProgramId' => '', 'roomId' => '', 'isConflict' => ''],
        'data' => [
            $row,
            [...$row, 'kode_dosen' => 'XYZ'],
            [...$row, 'kelas' => 'KELAS B', 'ruangan' => $other->room_code],
        ],
    ];
    $result = app(RoomScheduleImportService::class)->import($payload, $actor, 'weekly.json');
    expect($result['successful'])->toBeTrue()
        ->and(RoomWeeklyPattern::where('course_code', 'EX401')->where('course_class', 'KELAS A')->count())->toBe(2);

    $this->put($assign)->assertSessionHasErrors('room_assignment');
    expect($draft->fresh()->proposed_starts_at)->toBeNull();

    $period->update(['exam_ends_at' => '2026-10-06 17:00']);
    $ordinary = RoomBookingRequest::create([
        'user_id' => $actor->id, 'room_id' => $correct->id, 'type' => 'single', 'status' => 'pending',
        'start_date' => '2026-10-02', 'end_date' => '2026-10-02', 'start_time' => '09:00:00', 'end_time' => '10:30:00',
        'purpose' => 'Booking uji', 'participants' => 1,
    ]);
    $ordinary->occurrences()->create(['usage_date' => '2026-10-02', 'start_time' => '09:00:00', 'end_time' => '10:30:00']);
    $this->put($assign)->assertSessionHasErrors('room_assignment');
    expect($draft->fresh()->proposed_starts_at)->toBeNull()
        ->and($draft->activeRoomBookings()->exists())->toBeFalse();

    $ordinary->update(['status' => 'cancelled']);
    $this->put($assign)->assertSessionHasNoErrors()->assertRedirect(route('admin.exams.period.uts', ['academic_period_id' => $semester->id]));
    $booking = $draft->activeRoomBookings()->sole();
    expect($booking->room_id)->toBe($correct->id)
        ->and($draft->fresh()->proposed_starts_at->format('Y-m-d H:i'))->toBe('2026-10-02 09:00')
        ->and($draft->fresh()->proposed_ends_at->format('Y-m-d H:i'))->toBe('2026-10-02 10:30');
});
