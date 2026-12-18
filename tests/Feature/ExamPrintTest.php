<?php

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\ExamProctorProfile;
use App\Models\ExamPublishedSession;
use App\Models\Room;
use App\Models\RoomBookingRequest;
use App\Models\Student;
use App\Models\StudentCourse;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil', 'start_date' => '2026-08-01',
        'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $window = [
        'academic_period_id' => $this->semester->id, 'plotting_starts_at' => '2026-09-01 08:00',
        'plotting_ends_at' => '2026-09-29 17:00', 'exam_starts_at' => '2026-10-01 08:00', 'exam_ends_at' => '2026-10-06 17:00',
    ];
    $this->uts = ExamPeriod::create($window + ['type' => 'uts']);
    $this->uas = ExamPeriod::create($window + ['type' => 'uas']);
    $this->admin = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $this->admin->assignRole(Role::findOrCreate('admin'));
    $this->reader = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $this->reader->givePermissionTo('exams_read');
    $this->room = Room::create([
        'room_code' => 'KTT1.08', 'name' => 'Kelas 1.08', 'building' => 'A',
        'label' => 'KELAS', 'capacity' => 40, 'status' => 'Dapat Dipakai',
    ]);
});

function examPrintSchedule(ExamPeriod $period): ExamClassSchedule
{
    return ExamClassSchedule::create([
        'exam_period_id' => $period->id, 'course_code' => 'EX601', 'course_class' => 'A',
        'course_name' => 'Algoritma Uji', 'preview_participants' => 26, 'import_data' => ['lecturer_1' => 'D001'],
    ]);
}

function examPrintRoom(ExamClassSchedule $schedule, Room $room, User $admin, string $group): RoomBookingRequest
{
    return RoomBookingRequest::create([
        'room_id' => $room->id, 'user_id' => $admin->id, 'type' => 'single',
        'start_date' => '2026-10-02', 'end_date' => '2026-10-02',
        'start_time' => '08:00', 'end_time' => '10:00', 'purpose' => 'Ujian', 'participants' => 26, 'status' => 'approved',
        'booking_origin' => 'exam', 'exam_class_schedule_id' => $schedule->id, 'exam_participant_group' => $group,
    ]);
}

it('prints each room and snapshot roster, repeats attendance pages and rejects mismatched routes or permissions', function () {
    $class = examPrintSchedule($this->uts);
    $otherClass = examPrintSchedule($this->uas);
    $odd = examPrintRoom($class, $this->room, $this->admin, 'odd');
    $even = examPrintRoom($class, $this->room, $this->admin, 'even');
    $snapshot = ExamPublishedSession::create([
        'exam_period_id' => $this->uts->id, 'exam_class_schedule_id' => $class->id, 'room_booking_request_id' => $odd->id,
        'participant_group' => 'odd', 'starts_at' => '2026-10-02 08:00', 'ends_at' => '2026-10-02 10:00', 'details' => [],
    ]);
    $roster = [];
    for ($i = 1; $i <= 26; $i++) {
        $nim = sprintf('%06d', $i * 2 - 1);
        Student::create([
            'student_number' => $nim, 'name' => 'Peserta Ganjil '.$i, 'academic_year' => 2024, 'active_semester' => 4,
            'study_program' => 'Informatika', 'status' => 'Aktif',
        ]);
        $roster[] = ['exam_published_session_id' => $snapshot->id, 'student_number' => $nim];
    }
    DB::table('exam_published_participants')->insert($roster);
    Student::create([
        'student_number' => '099998', 'name' => 'Peserta Genap', 'academic_year' => 2024, 'active_semester' => 4,
        'study_program' => 'Informatika', 'status' => 'Aktif',
    ]);
    StudentCourse::create([
        'student_number' => '099998', 'course_code' => 'EX601', 'course_name' => 'Algoritma Uji', 'course_class' => 'A',
        'academic_year' => $this->semester->year, 'semester' => 4, 'academic_period_id' => $this->semester->id,
    ]);

    $url = route('admin.exams.period.attendance', ['uts', $class, $odd]);
    $bulk = route('admin.exams.period.attendance.batch', ['uts', $this->uts]);
    $student = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $student->assignRole(Role::findOrCreate('mahasiswa'));
    $student->givePermissionTo(['exams_read', 'exams_print_attendance']);
    $this->actingAs($student)->get($url)->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.exams.period.uts'))->assertOk()->assertSee('Cetak Presensi');
    $this->get(route('admin.exams.period.schedules.show', ['uts', $class]))->assertOk()->assertSee($url, false);
    $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertDownload('Presensi-Ujian.pdf');
    expect($pdf->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and(preg_match_all('~/Type\s*/Page\b~', $pdf->getContent()))->toBe(2);
    $all = $this->post($bulk, ['selected' => [$class->id]])->assertOk();
    expect(preg_match_all('~/Type\s*/Page\b~', $all->getContent()))->toBe(3);
    $this->get(route('admin.exams.period.attendance', ['uas', $otherClass, $odd]))->assertNotFound();
    $this->post($bulk, ['selected' => [$class->id, $otherClass->id]])->assertSessionHasErrors('selected');
    $this->post($bulk, ['selected' => [$class->id, $class->id]])->assertSessionHasErrors('selected.0');

    $even->update(['status' => 'cancelled']);
    $this->get(route('admin.exams.period.attendance', ['uts', $class, $even]))->assertNotFound();
    Role::findByName('admin')->revokePermissionTo('exams_print_attendance');
    $this->reader->assignRole(Role::findByName('admin'));
    $this->actingAs($this->reader)->get($url)->assertForbidden();

    if ($directory = getenv('DADU_EXAM_PRINT_SAMPLE_DIR')) {
        file_put_contents($directory.'/attendance.pdf', $all->getContent());
    }
});

it('prints eight private ID photos per sheet, deduplicates proctors and rejects missing and cross-period evidence', function () {
    Storage::fake('local');
    $schedule = examPrintSchedule($this->uts);
    $ids = [];
    for ($i = 1; $i <= 9; $i++) {
        $booking = examPrintRoom($schedule, $this->room, $this->admin, 'all');
        $user = User::factory()->create(['name' => 'Pengawas Uji '.$i]);
        $booking->examProctor()->create(['user_id' => $user->id, 'kind' => 'staff']);
        $photo = UploadedFile::fake()->image('card.png', $i % 2 ? 128 : 64, $i % 2 ? 64 : 128);
        $path = $photo->store('exam-proctor-ids', 'local');
        ExamProctorProfile::create([
            'exam_period_id' => $this->uts->id, 'user_id' => $user->id, 'kind' => 'staff', 'identity_number' => '000100',
            'phone' => '081234567890', 'bank' => 'BCA', 'account_number' => '00000005',
            'account_holder' => $user->name, 'photo_path' => $path,
        ]);
        $ids[] = $booking->id;
        $firstUser ??= $user;
    }
    $repeat = examPrintRoom($schedule, $this->room, $this->admin, 'all');
    $repeat->examProctor()->create(['user_id' => $firstUser->id, 'kind' => 'staff']);
    $missing = examPrintRoom($schedule, $this->room, $this->admin, 'all');
    $missingUser = User::factory()->create(['name' => 'Pengawas Belum Lengkap']);
    $missing->examProctor()->create(['user_id' => $missingUser->id, 'kind' => 'student']);
    $lecturer = examPrintRoom($schedule, $this->room, $this->admin, 'all');
    $lecturer->examProctor()->create(['user_id' => $missingUser->id, 'kind' => 'lecturer']);
    $foreign = examPrintRoom(examPrintSchedule($this->uas), $this->room, $this->admin, 'all');
    $foreign->examProctor()->create(['user_id' => $firstUser->id, 'kind' => 'staff']);

    $url = route('admin.exam-proctors.identities', $this->uts);
    $this->reader->syncRoles(Role::findOrCreate('Petugas'));
    $this->reader->givePermissionTo('exams_print_identities');
    $this->actingAs($this->reader)->post($url, ['selected' => [$ids[0]]])->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.exam-proctors.index', ['type' => 'uts']))
        ->assertOk()->assertSee('Cetak KTM/KTP')->assertSee('Belum diunggah')->assertSee('Sudah diunggah');
    $onePage = $this->post($url, ['selected' => [...array_slice($ids, 0, 8), $repeat->id]])->assertOk();
    expect(preg_match_all('~/Type\s*/Page\b~', $onePage->getContent()))->toBe(1);
    $pdf = $this->post($url, ['selected' => [...$ids, $repeat->id]])->assertOk()->assertDownload('Bukti-Pengawas-UTS.pdf');
    expect($pdf->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and(preg_match_all('~/Type\s*/Page\b~', $pdf->getContent()))->toBe(2);
    $this->post($url, ['selected' => [$ids[0], $missing->id]])->assertSessionHasErrors('selected');
    $this->post($url, ['selected' => [$lecturer->id]])->assertSessionHasErrors('selected');
    $this->post($url, ['selected' => [$foreign->id]])->assertSessionHasErrors('selected');

    if ($directory = getenv('DADU_EXAM_PRINT_SAMPLE_DIR')) {
        file_put_contents($directory.'/identities.pdf', $pdf->getContent());
    }
});
