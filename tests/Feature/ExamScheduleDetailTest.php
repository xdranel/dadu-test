<?php

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Student;
use App\Models\StudentCourse;
use App\Models\User;
use Spatie\Permission\Models\Role;

it('separates exam administration permissions and scopes the detail roster to the exam class', function () {
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil', 'start_date' => '2026-08-01',
        'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $oldSemester = AcademicPeriod::create([
        'year' => '2025/2026', 'semester' => 2, 'label' => 'Genap', 'start_date' => '2026-02-01',
        'end_date' => '2026-07-31', 'is_active' => false,
    ]);
    $period = ExamPeriod::create([
        'academic_period_id' => $semester->id, 'type' => 'uts',
        'plotting_starts_at' => '2026-09-01 08:00', 'plotting_ends_at' => '2026-09-29 17:00',
        'exam_starts_at' => '2026-10-01 08:00', 'exam_ends_at' => '2026-10-06 17:00',
    ]);
    $schedule = ExamClassSchedule::create([
        'exam_period_id' => $period->id, 'course_code' => 'EX303', 'course_class' => 'A', 'course_name' => 'Mata Kuliah Uji',
        'preview_participants' => 1, 'import_data' => [
            'method' => 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)',
            'question_url' => 'https://drive.google.com/file/d/contoh/view',
            'answer_url' => 'https://example.test/private',
        ],
    ]);

    foreach ([
        ['00121', 'Peserta Kelas A', 'A', $semester],
        ['00222', 'Peserta Kelas B', 'B', $semester],
        ['00323', 'Peserta Semester Lama', 'A', $oldSemester],
    ] as [$nim, $name, $class, $term]) {
        Student::create([
            'student_number' => $nim, 'name' => $name, 'academic_year' => 2024,
            'active_semester' => 4, 'study_program' => 'Informatika', 'status' => 'Aktif',
        ]);
        StudentCourse::create([
            'student_number' => $nim, 'course_code' => 'EX303', 'course_name' => 'Mata Kuliah Uji',
            'course_class' => $class, 'academic_year' => $term->year, 'semester' => 4, 'academic_period_id' => $term->id,
        ]);
    }

    $admin = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $role = Role::findOrCreate('admin');
    $admin->assignRole($role);
    expect($role->hasAllPermissions(['exams_read', 'exams_update', 'exams_import', 'exams_publish']))->toBeTrue();
    $role->syncPermissions(['exams_read']);
    $show = route('admin.exams.period.schedules.show', ['uts', $schedule]);
    $submit = route('admin.exams.period.schedules.update', ['uts', $schedule]);
    $slot = ['exam_date' => '2026-10-02', 'start_time' => '08:00', 'end_time' => '09:30'];

    $this->actingAs($admin)->get($show)->assertOk()
        ->assertSee('00121')->assertDontSee('00222')->assertDontSee('00323')
        ->assertSee('https://drive.google.com/file/d/contoh/view')->assertDontSee('https://example.test/private')
        ->assertDontSee('Simpan Jadwal');
    $this->get($show.'?q=Peserta+Kelas+B')->assertOk()->assertSee('Tidak ada peserta yang cocok dengan pencarian.')
        ->assertDontSee('00121')->assertDontSee('00222');
    $this->get(route('admin.exams.period.schedules.show', ['uas', $schedule]))->assertNotFound();
    $this->get(route('admin.exams.period.uts.settings'))->assertForbidden();
    $this->put($submit, $slot)->assertForbidden();
    $this->post(route('admin.exams.period.preview', 'uts'))->assertForbidden();
    $this->put(route('admin.exams.period.publication', 'uts'), ['academic_period_id' => $semester->id, 'published' => 1])
        ->assertForbidden();
    $this->put(route('admin.exams.period.rooms.assign', ['uts', $schedule]))->assertForbidden();

    $role->givePermissionTo('exams_update');
    $this->actingAs($admin->refresh())->get($show)->assertOk()->assertSee('Simpan Jadwal');
    $this->put($submit, [...$slot, 'exam_date' => '2026-10-07'])->assertSessionHasErrors('exam_date');
    $this->put($submit, $slot)->assertRedirect($show);
    expect($schedule->fresh()->proposed_starts_at->format('Y-m-d H:i'))->toBe('2026-10-02 08:00');

    $role->givePermissionTo('exams_publish');
    $this->actingAs($admin->refresh())->get(route('admin.exams.period.uts.settings'))->assertOk()
        ->assertSee('Terbitkan Jadwal')->assertDontSee('Simpan Jadwal');
    $this->put(route('admin.exams.period.save', 'uts'))->assertForbidden();
    $this->put(route('admin.exams.period.publication', 'uts'), ['academic_period_id' => $semester->id, 'published' => 1])
        ->assertRedirect();
    expect($period->fresh()->published_at)->not->toBeNull();
});
