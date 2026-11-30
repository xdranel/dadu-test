<?php

use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDraft;
use App\Models\User;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->admin->givePermissionTo(Permission::firstOrCreate(['name' => 'graduation_registration_review', 'guard_name' => 'web']));
    $this->schedule = fn (array $extra = []) => array_replace(['name' => 'Yudisium schedule',
        'open_at' => now()->subDay()->format('Y-m-d H:i:s'), 'close_at' => now()->addDay()->format('Y-m-d H:i:s'),
        'revision_open_at' => now()->addDays(2)->format('Y-m-d H:i:s'), 'revision_close_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
        'is_active' => true, 'is_revision_active' => true, 'show_to_students' => true], $extra);
});

test('yudisium period management requires both schedules and retains multiple active periods', function () {
    $first = GraduationPeriod::create(($this->schedule)());
    $this->actingAs($this->admin)->post(route('admin.graduation-periods.store'), ($this->schedule)(['name' => 'Second']))->assertRedirect()->assertSessionHasNoErrors();
    expect($first->fresh()->is_active)->toBeTrue()->and(GraduationPeriod::where('is_active', true)->count())->toBe(2);
    $missing = ($this->schedule)();
    unset($missing['revision_open_at'], $missing['revision_close_at']);
    $this->actingAs($this->admin)->post(route('admin.graduation-periods.store'), $missing)->assertSessionHasErrors(['revision_open_at', 'revision_close_at']);
});

test('yudisium student schedule visibility ends only after both dates and honors checkbox', function () {
    $period = GraduationPeriod::create(($this->schedule)());
    expect($period->isOpen())->toBeTrue()->and($period->revisionIsOpen())->toBeFalse();
    $this->travelTo(now()->addDays(2));
    expect($period->isOpen())->toBeFalse()->and($period->revisionIsOpen())->toBeTrue();
    expect(GraduationPeriod::visibleToStudents()->pluck('id')->all())->toContain($period->id);
    $period->update(['show_to_students' => false]);
    expect(GraduationPeriod::visibleToStudents()->exists())->toBeFalse();
    $period->update(['show_to_students' => true]);
    $this->travelTo(now()->addDays(2));
    expect(GraduationPeriod::visibleToStudents()->exists())->toBeFalse();
    $this->travelBack();
});

test('yudisium period management page displays schedule controls', function () {
    $this->actingAs($this->admin)->get(route('admin.graduation-periods.index'))->assertOk()
        ->assertSee('Revisi aktif')->assertSee('Tampilkan jadwal')->assertSee('Pendaftaran aktif');
});

test('yudisium legacy named registration protects period deletion', function () {
    $period = GraduationPeriod::create(($this->schedule)());
    GraduationRegistration::create(['student_number' => '1202200951', 'student_name' => 'Historical student',
        'graduation_period' => $period->name, 'status' => 'submitted']);
    $this->actingAs($this->admin)->delete(route('admin.graduation-periods.destroy', $period))->assertRedirect()->assertSessionHas('error');
    expect($period->fresh())->not->toBeNull();
});

test('yudisium legacy period remains readable without revision schedule', function () {
    $period = GraduationPeriod::create(['name' => 'Legacy', 'open_at' => now()->subDay(), 'close_at' => now()->addDay(), 'is_active' => true]);
    expect($period->isOpen())->toBeTrue()->and($period->revisionIsConfigured())->toBeFalse()->and($period->revisionHasExpired())->toBeFalse();
});

test('yudisium foreign key registrations and drafts protect period deletion after rename', function () {
    $period = GraduationPeriod::create(($this->schedule)());
    $registration = GraduationRegistration::create(['student_number' => '1202200952', 'student_name' => 'Linked student',
        'graduation_period_id' => $period->id, 'graduation_period' => 'Historic name', 'status' => 'submitted']);
    $this->actingAs($this->admin)->delete(route('admin.graduation-periods.destroy', $period))->assertSessionHas('error');
    expect($period->fresh())->not->toBeNull();
    $registration->delete();
    GraduationRegistrationDraft::create(['owner_user_id' => $this->admin->id,
        'student_number' => '1202200952', 'graduation_period_id' => $period->id]);
    $this->actingAs($this->admin)->delete(route('admin.graduation-periods.destroy', $period))->assertSessionHas('error');
    expect($period->fresh())->not->toBeNull();
});

test('yudisium rejects reversed schedules without switching another period off', function () {
    $this->actingAs($this->admin)->post(route('admin.graduation-periods.store'), ($this->schedule)([
        'close_at' => now()->subDays(2)->format('Y-m-d H:i:s'),
        'revision_close_at' => now()->format('Y-m-d H:i:s'),
    ]))->assertSessionHasErrors(['close_at', 'revision_close_at']);
});
