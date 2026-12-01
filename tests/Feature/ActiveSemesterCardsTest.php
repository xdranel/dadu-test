<?php

use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\SidangTaPeriod;
use Spatie\Permission\Models\Permission;
use Tests\Support\TaRoomScenario;

test('the review and settings cards follow the active academic semester', function () {
    $this->travelTo(now()->setDate(2026, 11, 19)->setTime(9, 0));
    $scenario = TaRoomScenario::make();
    $reviewer = $scenario['reviewer'];
    $reviewer->givePermissionTo(Permission::findOrCreate('graduation_registration_review'));
    $previous = $scenario['academic'];
    $current = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 2, 'label' => 'Semester terbaru',
        'start_date' => '2027-02-01', 'end_date' => '2027-07-31', 'is_active' => false,
    ]);
    $window = [
        'open_at' => now()->subDay(), 'close_at' => now()->addDay(),
        'revision_open_at' => now()->subDay(), 'revision_close_at' => now()->addDays(2),
        'is_active' => true, 'is_revision_active' => true,
    ];
    $scenario['period']->update(['academic_period_id' => $previous->id, 'name' => 'Sidang periode arsip'] + $window);
    $ta = SidangTaPeriod::create(['academic_period_id' => $current->id, 'name' => 'Sidang periode terbaru'] + $window);
    $oldGraduation = GraduationPeriod::create(['academic_period_id' => $previous->id, 'name' => 'Yudisium periode arsip'] + $window);
    GraduationPeriod::create(['academic_period_id' => $current->id, 'name' => 'Yudisium periode terbaru'] + $window);
    $unlinked = SidangTaPeriod::create(['name' => 'Sidang periode tanpa semester'] + $window);

    $previous->update(['is_active' => false]);
    $current->update(['is_active' => true]);
    $this->actingAs($reviewer);

    foreach (['admin.sidang-ta-periods.index', 'admin.sidang-ta-execution.settings'] as $settings) {
        $this->get(route($settings))->assertOk()
            ->assertSee('Sidang periode terbaru')->assertDontSee('Sidang periode arsip')->assertDontSee('Sidang periode tanpa semester');
        $this->get(route($settings, ['history' => 1]))->assertOk()->assertSee('Sidang periode arsip')
            ->assertSee('Sidang periode tanpa semester')->assertDontSee('Sidang periode terbaru');
    }

    $this->get(route('admin.graduation-periods.index'))->assertOk()
        ->assertSee('Yudisium periode terbaru')->assertDontSee('Yudisium periode arsip');
    $this->get(route('admin.graduation-periods.index', ['history' => 1]))->assertOk()
        ->assertSee('Yudisium periode arsip')->assertDontSee('Yudisium periode terbaru');

    $this->get(route('admin.sidang-ta-registrations.index'))->assertOk()
        ->assertSee('data-ta-period-banner="'.$ta->id.'"', false)->assertDontSee('Sidang periode arsip');
    $this->get(route('admin.sidang-ta-registrations.index', ['period' => $scenario['period']->public_id]))->assertOk()
        ->assertSee('Sidang periode arsip')->assertSee('Riwayat semester')->assertDontSee('data-period-countdown', false);
    $this->get(route('admin.graduation-registrations.index'))->assertOk()
        ->assertSee('Yudisium periode terbaru')->assertDontSee('Yudisium periode arsip');
    $this->get(route('admin.graduation-registrations.index', ['period' => $oldGraduation->id]))->assertOk()
        ->assertSee('Yudisium periode arsip')->assertSee('Riwayat semester')->assertDontSee('data-period-countdown', false);
    $this->get(route('admin.sidang-ta-execution.index'))->assertOk()
        ->assertSee('Sidang periode terbaru')->assertDontSee('Sidang periode arsip');

    expect($scenario['period']->fresh()->is_active)->toBeTrue()
        ->and($oldGraduation->fresh()->is_active)->toBeTrue()
        ->and($unlinked->fresh()->academic_period_id)->toBeNull();
});
