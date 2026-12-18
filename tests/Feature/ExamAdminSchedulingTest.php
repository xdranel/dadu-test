<?php

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Room;
use App\Models\RoomBookingRequest;
use App\Models\Student;
use App\Models\StudentCourse;
use App\Models\User;
use App\Support\ExamPlottingOptions;
use Spatie\Permission\Models\Role;

it('lets exam admins create a KRS class schedule after the lecturer deadline and edit the assessment separately', function () {
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $calendar = [
        'academic_period_id' => $semester->id, 'plotting_starts_at' => '2026-09-01 08:00',
        'plotting_ends_at' => '2026-09-29 17:00', 'exam_starts_at' => '2026-10-01 08:00', 'exam_ends_at' => '2026-10-06 17:00',
    ];
    $uts = ExamPeriod::create($calendar + ['type' => 'uts']);
    $uas = ExamPeriod::create($calendar + ['type' => 'uas']);
    $student = Student::create([
        'student_number' => '0001001', 'name' => 'Mahasiswa Uji', 'academic_year' => 2024, 'active_semester' => 4,
        'study_program' => 'Informatika', 'status' => 'Aktif',
    ]);
    $krs = StudentCourse::create([
        'student_number' => $student->student_number, 'course_code' => 'EX-ADMIN', 'course_name' => 'Ujian Admin',
        'course_class' => 'A', 'academic_year' => $semester->year, 'semester' => 4, 'academic_period_id' => $semester->id,
        'lecturer_code' => 'D001',
    ]);
    $admin = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $admin->assignRole(Role::findOrCreate('Akademik'));
    $lecturer = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $lecturer->assignRole(Role::findOrCreate('Pelaksana'));

    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 10, 2)->setTime(12, 0));
    $fields = [
        'assessment' => 'MENGERJAKAN SOAL UJIAN',
        'method' => 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)',
        'timing' => 'SESUAI KETENTUAN DOSEN PENGAMPU',
        'split' => 'SEMUA PESERTA DIGABUNG DALAM 1 RUANGAN',
        'question_type' => 'SOAL TERSEDIA DI LMS',
        'answer_type' => 'MENJAWAB DI LMS',
        'scratch_paper' => 'TIDAK PERLU',
        'proctor_type' => 'TIDAK PERLU PENGAWAS',
        'rules' => 'Aturan pertama',
    ];
    $payload = $fields + ['class_id' => $krs->id, 'exam_date' => '2026-10-03', 'start_time' => '10:00', 'end_time' => '11:30'];
    $base = '/dashboard/admin/exams/uts/periods/'.$uts->id.'/schedules';
    $this->actingAs($lecturer)->post($base, $payload)->assertForbidden();

    $this->actingAs($admin)->get(route('admin.exams.period.uts'))->assertOk()->assertSee('Tambah Jadwal Ujian');
    $this->get($base.'/create')->assertOk()->assertSee('EX-ADMIN');
    $this->post('/dashboard/admin/exams/uts/periods/'.$uas->id.'/schedules', $payload)->assertNotFound();
    $this->post($base, [...$payload, 'end_time' => '09:30'])->assertSessionHasErrors('end_time');
    $this->post($base, [...$payload, 'exam_date' => '2026-10-07'])->assertSessionHasErrors('exam_date');
    $this->post($base, [...$payload, 'question_url' => 'https://example.test/private'])->assertSessionHasErrors('question_url');
    $this->post($base, $payload)->assertSessionHasNoErrors()->assertRedirect();
    $schedule = ExamClassSchedule::sole();
    expect($schedule->course_code)->toBe('EX-ADMIN')->and($schedule->preview_participants)->toBe(1)
        ->and($schedule->proposed_starts_at->format('Y-m-d H:i'))->toBe('2026-10-03 10:00');
    $this->post($base, $payload)->assertSessionHasErrors('class_id');
    $schedule->forceFill(['lecturer_input' => $fields + ['lecturer_1' => 'D001'], 'import_data' => ['room_1' => 'KTT1.08']])->save();

    $edit = '/dashboard/admin/exams/uts/schedules/'.$schedule->id.'/assessment';
    $this->get($edit.'/edit')->assertOk()->assertSee('Aturan pertama');
    $this->put($edit, [...$fields, 'rules' => 'Aturan koreksi', 'question_url' => 'https://drive.google.com/file/d/sample/view'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $schedule->refresh();
    expect($schedule->assessmentData()['rules'])->toBe('Aturan koreksi')
        ->and($schedule->assessmentData()['room_1'])->toBe('KTT1.08')
        ->and($schedule->lecturer_input['rules'])->toBe('Aturan pertama')
        ->and($schedule->publishedSessions()->exists())->toBeFalse();

    $room = Room::create([
        'room_code' => 'KTT1.08', 'name' => 'Kelas', 'building' => 'A', 'capacity' => 20,
        'label' => 'KELAS', 'status' => 'Dapat Dipakai',
    ]);
    $booking = RoomBookingRequest::create([
        'room_id' => $room->id, 'user_id' => $admin->id, 'type' => 'single',
        'start_date' => '2026-10-03', 'end_date' => '2026-10-03', 'start_time' => '10:00', 'end_time' => '11:30',
        'status' => 'approved', 'purpose' => 'UTS', 'participants' => 1, 'booking_origin' => 'exam',
        'exam_class_schedule_id' => $schedule->id, 'exam_participant_group' => 'all',
    ]);
    $this->put($edit, ['assessment' => ExamPlottingOptions::NO_ASSESSMENT])->assertSessionHasErrors('assessment');
    $this->put($edit, [...$fields, 'rules' => 'Koreksi tanpa mengubah ruang'])->assertSessionHasNoErrors()->assertRedirect();
    expect($booking->fresh()->status)->toBe('approved');

    $booking->update(['status' => 'cancelled']);
    $this->put($edit, ['assessment' => ExamPlottingOptions::NO_ASSESSMENT])->assertSessionHasNoErrors()->assertRedirect();
    expect($schedule->fresh()->proposed_starts_at)->toBeNull();
    $schedule->forceFill(['admin_input' => ['assessment' => strtolower(ExamPlottingOptions::NO_ASSESSMENT)]])->save();
    $slot = route('admin.exams.period.schedules.update', ['uts', $schedule]);
    $this->put($slot, ['exam_date' => '2026-10-03', 'start_time' => '10:00', 'end_time' => '11:30'])
        ->assertSessionHasErrors('exam_date');
    $this->get(route('admin.exams.period.schedules.show', ['uts', $schedule]))->assertOk()
        ->assertDontSee('Ubah Tanggal dan Jam Ujian');

    $this->travelBack();
});
