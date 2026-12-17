<?php

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\ExamPublishedSession;
use App\Models\Room;
use App\Models\Student;
use App\Models\StudentCourse;
use App\Models\User;
use Spatie\Permission\Models\Role;

it('only shows published sessions for the student snapshot and hides withdrawn or cancelled allocations', function () {
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil', 'start_date' => '2026-08-01',
        'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $window = [
        'academic_period_id' => $semester->id, 'plotting_starts_at' => '2026-09-01 08:00',
        'plotting_ends_at' => '2026-09-29 17:00', 'exam_starts_at' => '2026-10-01 08:00',
        'exam_ends_at' => '2026-10-06 17:00',
    ];
    $period = ExamPeriod::create($window + ['type' => 'uts']);
    ExamPeriod::create($window + ['type' => 'uas']);
    $assessment = [
        'assessment' => 'MENGERJAKAN SOAL UJIAN', 'method' => 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)',
        'split' => 'DIBAGI 2 (JIKA PESERTA KELAS > 30)', 'rules' => 'Kalkulator boleh dibawa',
        'question_url' => 'https://drive.google.com/file/d/soal-rahasia/view',
    ];
    $class = ExamClassSchedule::create([
        'exam_period_id' => $period->id, 'course_code' => 'EX701', 'course_class' => 'A',
        'course_name' => 'Ujian Terbit', 'preview_participants' => 2, 'import_data' => $assessment,
        'proposed_starts_at' => '2026-10-02 09:00', 'proposed_ends_at' => '2026-10-02 10:30',
    ]);
    ExamClassSchedule::create([
        'exam_period_id' => $period->id, 'course_code' => 'EX702', 'course_class' => 'A',
        'course_name' => 'Draft Yang Belum Siap', 'preview_participants' => 1, 'import_data' => $assessment,
    ]);
    $oddRoom = Room::create([
        'room_code' => 'KTT1.08', 'name' => 'Kelas Ganjil', 'building' => 'A', 'label' => 'KELAS',
        'capacity' => 2, 'status' => 'Dapat Dipakai',
    ]);
    $evenRoom = Room::create([
        'room_code' => 'KTT1.09', 'name' => 'Kelas Genap', 'building' => 'A', 'label' => 'KELAS',
        'capacity' => 2, 'status' => 'Dapat Dipakai',
    ]);

    $role = Role::findOrCreate('mahasiswa');
    $accounts = [];
    $enrollments = [];
    foreach (['0121' => 'A', '0122' => 'A', '0123' => 'B'] as $nim => $classCode) {
        $student = Student::create([
            'student_number' => $nim, 'name' => 'Mahasiswa Uji', 'academic_year' => 2024, 'active_semester' => 4,
            'study_program' => 'Informatika', 'status' => 'Aktif',
        ]);
        $account = User::factory()->create([
            'username' => $student->student_number, 'employee_id' => $student->student_number,
            'status' => 'active', 'must_change_password' => false,
        ]);
        $account->assignRole($role);
        $accounts[$nim] = $account;
        $enrollments[$nim] = StudentCourse::create([
            'student_number' => $nim, 'course_code' => $class->course_code, 'course_name' => $class->course_name,
            'course_class' => $classCode, 'academic_year' => $semester->year, 'semester' => 4,
            'academic_period_id' => $semester->id, 'lecturer_code' => 'D001',
        ]);
    }

    $admin = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $admin->assignRole(Role::findOrCreate('Akademik'));
    $studentUts = route('exams.student.uts');
    $publication = route('admin.exams.period.publication', 'uts');
    $publish = ['academic_period_id' => $semester->id, 'published' => '1'];
    $this->actingAs($accounts['0121'])->get($studentUts)->assertNotFound();

    $this->actingAs($admin)->put(route('admin.exams.period.rooms.assign', ['uts', $class]), [
        'room_1_id' => $oddRoom->id, 'room_2_id' => $evenRoom->id,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->put($publication, $publish)->assertRedirect()->assertSessionHas('success',
        '1 jadwal diterbitkan. 1 jadwal belum siap ditampilkan.');
    expect(ExamPublishedSession::count())->toBe(2);

    $this->actingAs($accounts['0121'])->get($studentUts.'?student_number=0122')->assertOk()
        ->assertSee('Ujian Terbit')->assertSee('KTT1.08')->assertDontSee('KTT1.09')
        ->assertSee('Kalkulator boleh dibawa')->assertDontSee('soal-rahasia')->assertDontSee('Draft Yang Belum Siap');
    $this->get(route('exams.student.uas'))->assertNotFound();
    $this->actingAs($accounts['0122'])->get($studentUts)->assertOk()->assertSee('KTT1.09')->assertDontSee('KTT1.08');
    $this->actingAs($accounts['0123'])->get($studentUts)->assertOk()->assertDontSee('Ujian Terbit');

    $enrollments['0121']->update(['course_class' => 'B']);
    $enrollments['0123']->update(['course_class' => 'A']);
    $this->actingAs($accounts['0121'])->get($studentUts)->assertOk()->assertSee('KTT1.08');
    $this->actingAs($accounts['0123'])->get($studentUts)->assertOk()->assertDontSee('Ujian Terbit');

    $this->actingAs($admin)->put($publication, $publish)->assertRedirect();
    $this->actingAs($accounts['0121'])->get($studentUts)->assertOk()->assertDontSee('Ujian Terbit');
    $this->actingAs($accounts['0123'])->get($studentUts)->assertOk()->assertSee('KTT1.08');

    $this->actingAs($admin)->delete(route('admin.exams.period.rooms.cancel', ['uts', $class]), [
        'reason' => 'Lokasi diubah',
    ])->assertRedirect();
    $this->actingAs($accounts['0123'])->get($studentUts)->assertOk()->assertDontSee('Ujian Terbit');

    $semester->update(['is_active' => false]);
    $this->get($studentUts)->assertNotFound();
    $semester->update(['is_active' => true]);
    $this->actingAs($admin)->put($publication, [...$publish, 'published' => '0'])->assertRedirect();
    $this->actingAs($accounts['0123'])->get($studentUts)->assertNotFound();
});
