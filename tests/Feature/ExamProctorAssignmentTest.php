<?php

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\ExamProctorNote;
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

it('protects proctor assignment, prevents overlapping duties and hides cancelled rooms', function () {
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil', 'start_date' => '2026-08-01',
        'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $period = ExamPeriod::create([
        'academic_period_id' => $semester->id, 'type' => 'uts',
        'plotting_starts_at' => '2026-09-01 08:00', 'plotting_ends_at' => '2026-09-29 17:00',
        'exam_starts_at' => '2026-10-01 08:00', 'exam_ends_at' => '2026-10-06 17:00',
    ]);
    $class = ExamClassSchedule::create([
        'exam_period_id' => $period->id, 'course_code' => 'EX801', 'course_class' => 'A',
        'course_name' => 'Ujian Pengawasan', 'preview_participants' => 2,
        'import_data' => ['rules' => 'Boleh membawa kalkulator', 'question_url' => 'https://drive.google.com/file/d/soal-privat/view'],
    ]);

    $admin = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $admin->assignRole(Role::findOrCreate('admin'));
    $staffRole = Role::findOrCreate('Pelaksana');
    $staff = User::factory()->create(['name' => 'Pegawai Uji', 'auth_source' => 'sso', 'status' => 'active', 'must_change_password' => false]);
    $staff->forceFill(['sso_staff_number' => '000991'])->save();
    $staff->assignRole($staffRole);
    $unassigned = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $unassigned->assignRole($staffRole);

    [$first, $second] = array_map(function ($code) use ($admin, $class): RoomBookingRequest {
        $room = Room::create(['room_code' => $code, 'name' => $code, 'building' => 'A', 'capacity' => 20,
            'label' => 'KELAS', 'status' => 'Dapat Dipakai']);
        return RoomBookingRequest::create([
            'room_id' => $room->id, 'user_id' => $admin->id, 'type' => 'single',
            'start_date' => '2026-10-02', 'end_date' => '2026-10-02',
            'start_time' => '08:00', 'end_time' => '10:00', 'purpose' => 'UTS', 'participants' => 1, 'status' => 'approved',
            'booking_origin' => 'exam', 'exam_class_schedule_id' => $class->id,
            'exam_participant_group' => $code === 'KTT1.01' ? 'odd' : 'even',
        ]);
    }, ['KTT1.01', 'KTT1.02']);

    $own = route('exams.proctor.index');
    $assign = route('admin.exam-proctors.assign', $first);
    $this->actingAs($staff)->get($own)->assertForbidden();
    $this->put($assign, ['user_id' => $staff->id])->assertForbidden();
    $this->actingAs($admin)->get(route('admin.employees.index'))->assertOk()->assertSee('000991');
    $this->getJson(route('admin.exam-proctors.candidates', ['q' => '000991']))->assertOk()
        ->assertJsonCount(1)->assertJsonPath('0.id', $staff->id);
    $this->get(route('admin.exam-proctors.index'))->assertOk()->assertSee('Ujian Pengawasan');
    $this->put($assign, ['user_id' => $unassigned->id])->assertSessionHasErrors('user_id');
    $this->put($assign, ['user_id' => $staff->id])->assertSessionHasNoErrors()->assertRedirect();
    $this->put(route('admin.exam-proctors.assign', $second), ['user_id' => $staff->id])->assertSessionHasErrors('user_id');

    $this->actingAs($staff)->get($own)->assertOk()->assertSee('KTT1.01')->assertDontSee('KTT1.02');
    Storage::fake('local');
    $form = route('exams.proctor.profile.show', $first);
    $store = route('exams.proctor.profile.store', $first);
    $photo = route('exams.proctor.profile.photo', $first);
    $this->get($form)->assertOk()->assertSee('Foto KTP');
    $data = fn () => [
        'phone' => '081234567890', 'identity_number' => '000991', 'account_number' => '00123456789',
        'bank' => 'mandiri', 'account_holder' => 'Pegawai Uji', 'confirmed' => '1',
        'photo' => UploadedFile::fake()->createWithContent('ktp.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/1ioAAAAASUVORK5CYII='
        )),
    ];
    $this->post($store, [...$data(), 'bank' => 'GO PAY'])->assertSessionHasErrors('bank');
    $this->post($store, $data())->assertSessionHasNoErrors()->assertRedirect($own);
    $profile = ExamProctorProfile::sole();
    expect($profile->account_number)->toBe('00123456789')
        ->and($profile->getRawOriginal('account_number'))->not->toBe('00123456789');
    Storage::disk('local')->assertExists($profile->photo_path);
    $this->get($own)->assertOk()->assertSee('MANDIRI')->assertSee('6789')->assertDontSee('00123456789');
    $this->get($photo)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->post($store, $data())->assertConflict();
    $this->actingAs($unassigned)->get($photo)->assertForbidden();
    $this->get($own)->assertForbidden();

    foreach (['000101' => 'Peserta Ganjil', '000102' => 'Peserta Genap', '000103' => 'Peserta KRS Baru'] as $nim => $name) {
        Student::create([
            'student_number' => $nim, 'name' => $name, 'academic_year' => 2024, 'active_semester' => 4,
            'study_program' => 'Informatika', 'status' => 'Aktif',
        ]);
        StudentCourse::create([
            'student_number' => $nim, 'course_code' => $class->course_code, 'course_name' => $class->course_name,
            'course_class' => 'A', 'academic_year' => $semester->year, 'semester' => 4, 'academic_period_id' => $semester->id,
        ]);
    }
    $detail = route('exams.proctor.show', $first);
    $notes = route('exams.proctor.notes.store', $first);
    $input = ['student_number' => '000101', 'body' => 'Mahasiswa hadir terlambat'];
    $this->get($detail)->assertForbidden();
    $this->post($notes, $input)->assertForbidden();
    $this->actingAs($staff);
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 10, 2)->setTime(7, 59, 59));
    $this->get($own)->assertOk()->assertSee('Belum dimulai')->assertDontSee('href="'.$detail.'"', false);
    $this->get($detail)->assertForbidden();
    $this->post($notes, $input)->assertForbidden();
    $this->travel(1)->seconds();
    $this->get($own)->assertOk()->assertSee('href="'.$detail.'"', false);
    $this->get($detail)->assertOk()->assertSee('Peserta Ganjil')->assertSee('Peserta KRS Baru')
        ->assertDontSee('Peserta Genap')->assertSee('Boleh membawa kalkulator')->assertDontSee('soal-privat');
    $snapshot = ExamPublishedSession::create([
        'exam_period_id' => $period->id, 'exam_class_schedule_id' => $class->id, 'room_booking_request_id' => $first->id,
        'participant_group' => 'odd', 'starts_at' => '2026-10-02 08:00', 'ends_at' => '2026-10-02 10:00', 'details' => [],
    ]);
    DB::table('exam_published_participants')->insert(['exam_published_session_id' => $snapshot->id, 'student_number' => '000101']);
    $this->get($detail)->assertOk()->assertDontSee('Peserta KRS Baru');
    $this->post($notes, [...$input, 'student_number' => '000102'])->assertSessionHasErrors('student_number');
    $this->post($notes, [...$input, 'student_number' => '000103'])->assertSessionHasErrors('student_number');
    $this->post($notes, $input)->assertSessionHasNoErrors()->assertRedirect($detail);
    $note = ExamProctorNote::sole();
    $cancel = route('exams.proctor.notes.destroy', [$first, $note]);
    $this->delete($cancel)->assertRedirect($detail);
    $this->assertSoftDeleted($note);
    $this->post($notes, $input)->assertRedirect($detail);
    $note = ExamProctorNote::sole();
    $this->travelTo(now('Asia/Jakarta')->setTime(10, 0));
    $this->delete(route('exams.proctor.notes.destroy', [$first, $note]))->assertForbidden();
    $this->post($notes, [...$input, 'body' => 'Catatan setelah ujian'])->assertRedirect($detail);
    $this->get($detail)->assertOk()->assertSee('Catatan setelah ujian')->assertDontSee('Batalkan catatan');
    $editNote = route('admin.exams.period.notes.update', ['uts', $class, $note]);
    $this->patch($editNote, ['body' => 'Koreksi'])->assertForbidden();
    $this->actingAs($admin)->patch(route('admin.exams.period.notes.update', ['uas', $class, $note]), ['body' => 'Koreksi'])
        ->assertNotFound();
    $this->patch($editNote, ['body' => 'Koreksi oleh akademik'])->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('admin.exams.period.schedules.show', ['uts', $class]))->assertOk()->assertSee('Koreksi oleh akademik');
    $this->delete(route('admin.exams.period.notes.destroy', ['uts', $class, $note]))->assertRedirect();
    $this->assertSoftDeleted($note);
    $this->travelBack();

    $first->update(['status' => 'cancelled']);
    $this->actingAs($staff)->get($own)->assertForbidden();
    $this->get($detail)->assertForbidden();
    $this->post($notes, $input)->assertForbidden();

    $this->actingAs($admin)->put(route('admin.exam-proctors.assign', $second), ['user_id' => $staff->id])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->put(route('admin.exam-proctors.assign', $second), ['user_id' => null])->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($staff)->get($own)->assertForbidden();
});
