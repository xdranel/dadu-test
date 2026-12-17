<?php

use App\Models\AcademicPeriod;
use App\Models\ExamPeriod;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil 2026/2027',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $this->actor = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $this->form = [
        'academic_period_id' => $this->semester->id,
        'plotting_starts_at' => '2026-09-01T08:00',
        'plotting_ends_at' => '2026-09-30T15:00',
        'exam_starts_at' => '2026-10-07T08:00',
        'exam_ends_at' => '2026-10-14T15:00',
    ];
});

it('keeps each exam type and semester independent from calendar edits and publication', function () {
    $this->actor->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($this->actor)->get(route('admin.exams.period.uts'))->assertOk()
        ->assertSee('Ganjil 2026/2027')
        ->assertSee(route('admin.exams.period.uas'))
        ->assertSee(route('admin.exams.period.uts.settings', ['academic_period_id' => $this->semester->id]))
        ->assertSee('Belum ada jadwal ujian untuk semester ini.')
        ->assertDontSee('Simpan Jadwal');

    foreach (['uts', 'uas'] as $type) {
        $this->put(route('admin.exams.period.save', $type), $this->form)->assertRedirect();
    }

    $this->put(route('admin.exams.period.publication', 'uts'), [
        'academic_period_id' => $this->semester->id,
        'published' => '1',
    ])->assertRedirect();

    $other = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 2, 'label' => 'Genap 2026/2027',
        'start_date' => '2027-02-01', 'end_date' => '2027-07-31', 'is_active' => false,
    ]);
    $this->put(route('admin.exams.period.save', 'uts'), [
        'academic_period_id' => $other->id,
        'plotting_starts_at' => '2027-02-01T08:00',
        'plotting_ends_at' => '2027-02-20T15:00',
        'exam_starts_at' => '2027-03-01T08:00',
        'exam_ends_at' => '2027-03-07T15:00',
    ])->assertRedirect();

    $this->get(route('admin.exams.period.uts.settings', ['academic_period_id' => $other->id]))
        ->assertOk()->assertSee('2027-03-01T08:00')->assertDontSee('2026-10-07T08:00');

    $this->put(route('admin.exams.period.save', 'uts'), [
        ...$this->form, 'exam_ends_at' => '2026-10-15T16:15', 'published_at' => null,
    ])->assertRedirect();

    $uts = ExamPeriod::where('academic_period_id', $this->semester->id)->where('type', 'uts')->sole();
    expect(ExamPeriod::count())->toBe(3)
        ->and($uts->published_at)->not->toBeNull()
        ->and($uts->exam_ends_at->format('Y-m-d H:i'))->toBe('2026-10-15 16:15')
        ->and(ExamPeriod::where('type', 'uas')->sole()->published_at)->toBeNull()
        ->and(ExamPeriod::where('academic_period_id', $other->id)->sole()->published_at)->toBeNull();

    $this->put(route('admin.exams.period.publication', 'uts'), [
        'academic_period_id' => $this->semester->id,
        'published' => '0',
    ])->assertRedirect();

    expect($uts->fresh()->published_at)->toBeNull();
});

it('validates both ranges and only publishes existing periods', function () {
    $this->actor->assignRole(Role::findOrCreate('Akademik'));
    $this->actingAs($this->actor);

    $this->put(route('admin.exams.period.save', 'uts'), [
        ...$this->form,
        'plotting_ends_at' => $this->form['plotting_starts_at'],
        'exam_ends_at' => '2026-10-01T08:00',
    ])->assertSessionHasErrors(['plotting_ends_at', 'exam_ends_at']);

    $this->put(route('admin.exams.period.save', 'uas'), [
        ...$this->form, 'exam_starts_at' => '2026-02-30T08:00',
    ])->assertSessionHasErrors('exam_starts_at');

    $this->put(route('admin.exams.period.publication', 'uts'), [
        'academic_period_id' => $this->semester->id,
        'published' => '1',
    ])->assertNotFound();

    expect(ExamPeriod::count())->toBe(0);
});

it('restricts calendar routes to administrative roles', function () {
    $this->get(route('admin.exams.period.uts'))->assertRedirect(route('login'));

    foreach (['mahasiswa', 'Pelaksana'] as $role) {
        $this->actor->syncRoles([Role::findOrCreate($role)]);
        $this->actingAs($this->actor)->get(route('admin.exams.period.uts'))->assertForbidden();
        $this->put(route('admin.exams.period.save', 'uas'), $this->form)->assertForbidden();
        $this->put(route('admin.exams.period.publication', 'uas'), [
            'academic_period_id' => $this->semester->id,
            'published' => '1',
        ])->assertForbidden();
    }

    expect(ExamPeriod::count())->toBe(0);
});

it('preserves the semester identity once an exam calendar references it', function () {
    $this->actor->assignRole(Role::findOrCreate('Akademik'));
    $this->actingAs($this->actor)->put(route('admin.exams.period.save', 'uts'), $this->form)->assertRedirect();

    $this->put(route('academic_periods.update', $this->semester), [
        'year' => '2027/2028', 'semester' => 1, 'label' => 'Ganjil 2027/2028',
        'start_date' => '2027-08-01', 'end_date' => '2028-01-31',
    ])->assertSessionHasErrors('year');

    expect($this->semester->fresh()->year)->toBe('2026/2027');
});
