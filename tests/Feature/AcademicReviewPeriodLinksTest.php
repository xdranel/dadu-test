<?php

use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\SidangTaPeriod;
use App\Models\SidangTaRegistration;
use App\Models\User;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->reviewPeriodEditor = User::factory()->create();
    $this->reviewPeriodEditor->assignRole('admin');
    foreach (['sidang_ta_period_read', 'sidang_ta_period_create', 'sidang_ta_period_update',
        'graduation_registration_review', 'student_update'] as $permission) {
        $this->reviewPeriodEditor->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
    }
    $this->semesterForReview = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 2, 'label' => 'Genap aktif',
        'start_date' => '2027-01-01', 'end_date' => '2027-06-30', 'is_active' => true,
    ]);
    $this->reviewSchedule = [
        'name' => 'Periode 2', 'open_at' => '2027-01-01 00:00', 'close_at' => '2027-02-01 00:00',
        'revision_open_at' => '2027-02-02 00:00', 'revision_close_at' => '2027-02-10 00:00',
        'is_active' => true, 'is_revision_active' => true,
    ];
});

test('creates review periods with an explicit academic semester', function (string $routes, string $model) {
    $this->actingAs($this->reviewPeriodEditor)
        ->post(route($routes.'.store'), $this->reviewSchedule)
        ->assertSessionHasErrors('academic_period_id');
    $this->post(route($routes.'.store'), $this->reviewSchedule + ['academic_period_id' => 999999])
        ->assertSessionHasErrors('academic_period_id');
    $this->post(route($routes.'.store'), $this->reviewSchedule + ['academic_period_id' => $this->semesterForReview->id])
        ->assertSessionHasNoErrors()->assertRedirect();

    $period = $model::query()->sole();
    expect($period->academicPeriod->is($this->semesterForReview))->toBeTrue();
    expect($period->is_active)->toBeTrue();
    $this->get(route($routes.'.index'))->assertOk()
        ->assertSee('Semester Akademik')->assertSee('Genap aktif');
})->with([
    'Sidang TA' => ['admin.sidang-ta-periods', SidangTaPeriod::class],
    'Yudisium' => ['admin.graduation-periods', GraduationPeriod::class],
]);

test('academic semester identity is protected when a service period references it', function (string $model) {
    $model::create($this->reviewSchedule + ['academic_period_id' => $this->semesterForReview->id]);
    $changes = ['year' => '2027/2028', 'semester' => 1, 'label' => 'New label',
        'start_date' => '2027-07-01', 'end_date' => '2027-12-31'];

    $this->actingAs($this->reviewPeriodEditor)
        ->put(route('academic_periods.update', $this->semesterForReview), $changes)->assertSessionHasErrors('year');
    expect($this->semesterForReview->fresh()->year)->toBe('2026/2027');
})->with([
    'Sidang TA' => [SidangTaPeriod::class],
    'Yudisium' => [GraduationPeriod::class],
]);

test('keeps legacy periods unlinked until an admin explicitly selects a semester', function (string $routes, string $model) {
    $period = $model::create($this->reviewSchedule);
    $this->actingAs($this->reviewPeriodEditor)
        ->get(route($routes.'.index', ['history' => 1]))->assertOk()->assertSee('Belum tertaut');
    $this->put(route($routes.'.update', $period), $this->reviewSchedule)->assertSessionHasNoErrors();
    expect($period->fresh()->academic_period_id)->toBeNull();
    $this->put(route($routes.'.update', $period), $this->reviewSchedule + ['academic_period_id' => $this->semesterForReview->id])
        ->assertSessionHasNoErrors();
    $this->put(route($routes.'.update', $period), $this->reviewSchedule)->assertSessionHasNoErrors();
    expect($period->fresh()->academicPeriod->is($this->semesterForReview))->toBeTrue();
})->with([
    'Sidang TA' => ['admin.sidang-ta-periods', SidangTaPeriod::class],
    'Yudisium' => ['admin.graduation-periods', GraduationPeriod::class],
]);

test('student schedules follow semester activation and do not fall back to unlinked periods', function (string $model) {
    $old = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil',
        'start_date' => '2026-08-01', 'end_date' => '2026-12-31',
    ]);
    $schedule = [
        'name' => 'Periode sebelumnya', 'open_at' => now()->subDay(), 'close_at' => now()->addDay(),
        'is_active' => true, 'show_to_students' => true,
    ];
    $previous = $model::create($schedule + ['academic_period_id' => $old->id]);
    $unlinked = $model::create(array_replace($schedule, ['name' => 'Periode belum tertaut']));
    expect($model::openForRegistration()->count())->toBe(0);
    expect($model::visibleToStudents()->count())->toBe(0);

    $this->actingAs($this->reviewPeriodEditor)->post(route('academic_periods.activate', $old))->assertRedirect();
    expect($model::openForRegistration()->sole()->id)->toBe($previous->id);
    expect($model::visibleToStudents()->sole()->id)->toBe($previous->id);
    expect($previous->fresh()->isInStudentSemester())->toBeTrue();
    expect($unlinked->isInStudentSemester())->toBeFalse();

    $this->post(route('academic_periods.activate', $this->semesterForReview))->assertRedirect();
    expect($model::openForRegistration()->count())->toBe(0);
    expect($previous->fresh()->is_active)->toBeTrue();
})->with(['Sidang TA' => [SidangTaPeriod::class], 'Yudisium' => [GraduationPeriod::class]]);

test('linking a historical period restores its review rows when its semester is reactivated', function (bool $yudisium) {
    $old = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil 2026',
        'start_date' => '2026-08-01', 'end_date' => '2026-12-31',
    ]);
    $schedule = array_replace($this->reviewSchedule, [
        'name' => 'Periode Historis untuk Ditautkan',
        'open_at' => now()->subDay()->toDateTimeString(), 'close_at' => now()->addDay()->toDateTimeString(),
        'revision_open_at' => now()->toDateTimeString(), 'revision_close_at' => now()->addDays(2)->toDateTimeString(),
    ]);
    $studentName = 'Mahasiswa Uji Semester Asal';
    if ($yudisium) {
        $period = GraduationPeriod::create($schedule);
        GraduationRegistration::create([
            'student_number' => '909111', 'student_name' => $studentName, 'study_program' => 'Informatika',
            'graduation_period' => $period->name, 'graduation_period_id' => $period->id, 'status' => 'approved',
        ]);
    } else {
        $period = SidangTaPeriod::create($schedule);
        SidangTaRegistration::create([
            'student_number' => '909111', 'student_name' => $studentName, 'study_program' => 'Informatika',
            'sidang_ta_period_id' => $period->id, 'status' => 'approved', 'student_phone' => '081234567890',
            'parent_phone' => '081234567891', 'graduation_payment_date' => today(), 'diploma_biodata_accurate' => true,
            'academic_snapshot' => ['admission' => ['eprt' => ['mode' => 'automatic']]],
        ]);
        $this->reviewPeriodEditor->givePermissionTo(Permission::findOrCreate('sidang_ta_registration_review', 'web'));
    }
    $settings = $yudisium ? 'admin.graduation-periods' : 'admin.sidang-ta-periods';
    $reviews = $yudisium ? ['admin.graduation-registrations.index']
        : ['admin.sidang-ta-registrations.index', 'admin.sidang-ta-execution.index'];

    $this->actingAs($this->reviewPeriodEditor)
        ->get(route($settings.'.index'))->assertOk()->assertSee('periode belum tertaut');
    foreach ($reviews as $review) {
        $this->get(route($review, ['academic_period' => $old->id, 'period_scope' => 'all']))->assertOk()->assertDontSee($studentName);
        $this->get(route($review, ['academic_period' => 'unlinked', 'period_scope' => 'all']))->assertOk()->assertSee($studentName);
    }
    $this->put(route($settings.'.update', $period), $schedule + ['academic_period_id' => $old->id])->assertSessionHasNoErrors();
    $this->post(route('academic_periods.activate', $old))->assertRedirect();
    $this->get(route($settings.'.index'))->assertOk()->assertSee($period->name);
    foreach ($reviews as $review) {
        $this->get(route($review))->assertOk()->assertSee($studentName);
        $this->get(route($review, ['academic_period' => $old->id, 'period_scope' => 'all']))->assertOk()->assertSee($studentName);
    }
})->with(['Sidang TA dan Pelaksanaan' => [false], 'Yudisium' => [true]]);
