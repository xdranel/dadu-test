<?php

use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\SidangTaPeriod;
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
