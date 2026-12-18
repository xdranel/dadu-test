<?php

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Lecturer;
use App\Models\Student;
use App\Models\StudentCourse;
use App\Models\User;
use App\Support\PermissionRegistry;
use Spatie\Permission\Models\Role;

it('restricts lecturer plotting to verified teachers, their KRS classes, and the active plotting window', function () {
    $this->travelTo(now()->setDate(2026, 9, 18)->setTime(9, 0));
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil', 'start_date' => '2026-08-01',
        'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $period = ExamPeriod::create([
        'academic_period_id' => $semester->id, 'type' => 'uts',
        'plotting_starts_at' => '2026-09-01 08:00', 'plotting_ends_at' => '2026-09-29 17:00',
        'exam_starts_at' => '2026-10-01 08:00', 'exam_ends_at' => '2026-10-06 17:00',
    ]);

    $role = Role::findOrCreate('Pelaksana');
    $teacher = User::factory()->create([
        'email' => 'dosen-plotting@example.test', 'email_verified_at' => now(),
        'status' => 'active', 'auth_source' => 'sso', 'must_change_password' => false,
    ]);
    $staff = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $teacher->assignRole($role);
    $staff->assignRole($role);
    Lecturer::create([
        'name' => 'Dosen Uji', 'lecturer_code' => 'UJI', 'email_domain' => $teacher->email, 'active_status' => 'Aktif',
    ]);
    foreach ([['19101', 'KELAS-MILIK-DOSEN', 'UJI'], ['19102', 'KELAS-DOSEN-LAIN', 'LAIN']] as [$nim, $class, $code]) {
        Student::create([
            'student_number' => $nim, 'name' => 'Mahasiswa Uji', 'academic_year' => 2024,
            'active_semester' => 4, 'study_program' => 'Informatika', 'status' => 'Aktif',
        ]);
        StudentCourse::create([
            'student_number' => $nim, 'course_code' => 'EX401', 'course_name' => 'Mata Kuliah Pengujian',
            'course_class' => $class, 'academic_year' => $semester->year, 'semester' => 4,
            'academic_period_id' => $semester->id, 'lecturer_code' => $code, 'study_program' => 'Informatika',
        ]);
    }

    $index = route('exams.lecturer.uts');
    $formUrl = route('exams.lecturer.form', ['uts', $period, 'course_code' => 'EX401', 'course_class' => 'KELAS-MILIK-DOSEN']);
    $otherForm = route('exams.lecturer.form', ['uts', $period, 'course_code' => 'EX401', 'course_class' => 'KELAS-DOSEN-LAIN']);
    $save = route('exams.lecturer.save', ['uts', $period]);

    $this->actingAs($teacher)->get($index)->assertForbidden();
    expect(PermissionRegistry::allNames())->toContain('exams_plot_lecturer');
    $role->givePermissionTo('exams_plot_lecturer');
    $this->actingAs($staff)->get($index)->assertForbidden();
    $this->actingAs($teacher->refresh())->get($index)->assertOk()
        ->assertSee('KELAS-MILIK-DOSEN')->assertSee('Tambahkan Ujian')->assertDontSee('KELAS-DOSEN-LAIN');
    $this->get($formUrl)->assertOk()->assertSee('Mata Kuliah Pengujian');
    $this->get($otherForm)->assertForbidden();

    $data = [
        'course_code' => 'EX401', 'course_class' => 'KELAS-MILIK-DOSEN', 'assessment' => 'MENGERJAKAN SOAL UJIAN',
        'method' => 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)', 'timing' => 'JADWAL SERENTAK se-TUNC',
        'split' => 'SEMUA PESERTA DIGABUNG DALAM 1 RUANGAN', 'question_type' => 'SOAL TERSEDIA DI LMS',
        'answer_type' => 'MENJAWAB DI LMS', 'scratch_paper' => 'TIDAK PERLU',
        'proctor_type' => 'DOSEN PENGAMPU', 'proposed_date' => '2026-10-02', 'rules' => 'Kalkulator diizinkan',
    ];

    $this->put($save, [...$data, 'course_class' => 'KELAS-DOSEN-LAIN'])->assertForbidden();
    $this->put($save, [...$data, 'proposed_date' => '2026-10-07'])->assertSessionHasErrors('proposed_date');
    $this->put($save, [...$data, 'question_url' => 'https://example.test/soal'])->assertSessionHasErrors('question_url');
    $this->put($save, $data)->assertRedirect();
    $schedule = ExamClassSchedule::sole();
    expect($schedule->lecturer_input['timing'])->toBe('JADWAL SERENTAK se-TUNC')
        ->and($schedule->lecturer_input['proposed_date'])->toBe('2026-10-02')
        ->and($schedule->assessmentData()['lecturer_1'])->toBe('UJI')
        ->and($schedule->import_data)->toBe([])
        ->and($schedule->activeRoomBookings()->exists())->toBeFalse();

    $ownDetail = route('exams.lecturer.show', ['uts', $period, 'course_code' => 'EX401', 'course_class' => 'KELAS-MILIK-DOSEN']);
    $otherDetail = route('exams.lecturer.show', ['uts', $period, 'course_code' => 'EX401', 'course_class' => 'KELAS-DOSEN-LAIN']);
    $this->get($ownDetail)->assertOk()->assertSee('19101')->assertDontSee('19102')->assertDontSee('Simpan Jadwal');
    $this->get($otherDetail)->assertForbidden();

    $schedule->forceFill(['admin_input' => ['assessment' => $data['assessment'], 'rules' => 'Aturan admin']])->save();
    $this->get($index)->assertOk()->assertSee('Asesmen ditetapkan admin')->assertDontSee('Ubah Plotting');
    $this->get($formUrl)->assertForbidden();
    $this->put($save, $data)->assertForbidden();
    expect($schedule->fresh()->assessmentData()['rules'])->toBe('Aturan admin');

    $this->travelTo(now()->setDate(2026, 9, 30));
    $this->get($index)->assertOk()->assertSee('Plotting dosen sedang ditutup.')->assertDontSee('Ubah Plotting');
    $this->get($formUrl)->assertForbidden();
    $this->put($save, [...$data, 'rules' => 'Diubah sesudah tenggat'])->assertForbidden();
    expect($schedule->fresh()->lecturer_input['rules'])->toBe('Kalkulator diizinkan');
});
