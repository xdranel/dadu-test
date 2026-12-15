<?php

use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use App\Services\GraduationDraftService;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(12, 0));
    $active = ['year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true];
    $this->semester = AcademicPeriod::create($active);
    $this->makePeriod = fn (AcademicPeriod $semester, string $name) => GraduationPeriod::create([
        'academic_period_id' => $semester->id, 'name' => $name, 'open_at' => now()->subDays(2),
        'close_at' => now()->addDays(2), 'is_active' => true,
    ]);
    $this->period = ($this->makePeriod)($this->semester, 'Yudisium I');
    $this->admin = User::factory()->create(['status' => 'active']);
    $this->admin->assignRole(Role::findOrCreate('admin'));
    $this->admin->givePermissionTo([Permission::findOrCreate('graduation_registration_review'), Permission::findOrCreate('student_update')]);
    $this->makeParticipant = function (string $number) {
        Student::create(['name' => 'Peserta '.$number, 'student_number' => $number,
            'email' => $number.'@mahasiswa.test', 'study_program' => 'Informatika', 'academic_year' => 2022]);
        return GraduationRegistration::create([
            'student_number' => $number, 'student_name' => 'Peserta '.$number, 'study_program' => 'Informatika',
            'graduation_period' => $this->period->name, 'graduation_period_id' => $this->period->id,
            'status' => 'approved', 'requirements_version' => 1,
        ])->refresh();
    };
    $this->participant = ($this->makeParticipant)('1202200555');
    $this->url = fn (string $action, $param = []) => route('admin.graduation-execution.'.$action, $param);
    $this->open = function (GraduationPeriod $period) {
        $this->put(($this->url)('settings.update', $period), [
            'start_at' => now()->subHour()->format('Y-m-d\TH:i'), 'end_at' => now()->addHour()->format('Y-m-d\TH:i'),
            'is_active' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();
    };
    $this->decide = fn ($registration, string $result, ?string $reason = null) => $this->post(($this->url)('outcomes'), [
        'ids' => [$registration->id], 'versions' => [$registration->id => $registration->fresh()->execution_version],
        'result' => $result, 'pending_reason' => $reason,
    ]);
    $this->actingAs($this->admin);
});

test('admin manages the execution schedule, notes, final outcome and cancellation', function () {
    $registration = $this->participant;
    $this->get(($this->url)('index'))->assertOk()->assertSee('Review Pelaksanaan Yudisium')->assertSee($registration->student_number);
    $this->get(($this->url)('settings'))->assertOk()->assertSee('Yudisium I');
    ($this->decide)($registration, 'passed')->assertSessionHasErrors('execution');
    ($this->open)($this->period);
    $this->get(($this->url)('show', $registration))->assertOk()->assertSee('Catatan Input Manual');
    $this->get(($this->url)('export', ['study_program' => 'Informatika']))->assertOk()->assertDownload();
    $this->patch(($this->url)('note', $registration), ['version' => 0, 'notes' => 'Catatan admin'])->assertRedirect();
    ($this->decide)($registration, 'failed')->assertSessionHasNoErrors()->assertRedirect();
    expect($registration->fresh()->execution_result)->toBe('failed')
        ->and($registration->fresh()->execution_notes)->toBe('Catatan admin')
        ->and($registration->fresh()->lock_version)->toBe(0)
        ->and($registration->fresh()->status)->toBe('approved');
    expect(app(GraduationDraftService::class)->approvedRegistration($registration->student_number))->toBeNull();
    $this->post(($this->url)('undo', $registration), ['version' => 2])->assertSessionHasNoErrors()->assertRedirect();
    expect($registration->fresh()->execution_result)->toBe('pending')
        ->and($registration->logs()->where('action', 'execution_outcome_undone')->count())->toBe(1);
});

test('execution shows masked URLs to authorized viewers and blocks student access', function () {
    $registration = $this->participant;
    $show = ($this->url)('show', $registration);
    $legacy = ($this->url)('show', $registration->id);
    expect(Str::isUuid($registration->getRouteKey()))->toBeTrue()
        ->and(Str::isUuid($this->period->getRouteKey()))->toBeTrue();
    $this->get(($this->url)('index', ['period' => $this->period->public_id]))->assertOk()
        ->assertSee($show, false)->assertDontSee($legacy.'"', false);
    $this->get($legacy)->assertRedirect($show)->assertHeader('Cache-Control', 'no-store, private');
    $this->get(($this->url)('settings'))->assertOk()
        ->assertSee(($this->url)('settings.update', $this->period), false);

    $owner = User::factory()->create(['status' => 'active', 'employee_id' => $registration->student_number]);
    $owner->givePermissionTo(Permission::findOrCreate('graduation_registration_read'));
    $this->actingAs($owner)->get($show)->assertForbidden();
    $this->get($legacy)->assertForbidden()->assertHeaderMissing('Location');
    $this->patch(($this->url)('note', $registration), ['version' => 0, 'notes' => 'Perubahan'])->assertForbidden();
    ($this->decide)($registration, 'passed')->assertForbidden();
});

test('semester activation carries only explicit carry overs and the first new period receives them', function () {
    $docs = ($this->makeParticipant)('1202200556');
    ($this->open)($this->period);
    ($this->decide)($this->participant, 'pending', 'carry_over')->assertSessionHasNoErrors();
    ($this->decide)($docs, 'pending', 'documents')->assertSessionHasNoErrors();
    $next = AcademicPeriod::create(['year' => '2026/2027', 'semester' => 2, 'label' => 'Genap',
        'start_date' => '2027-02-01', 'end_date' => '2027-07-31']);
    $this->post(route('academic_periods.activate', $next))->assertRedirect();
    $registration = $this->participant->fresh();
    expect($registration->outcome_academic_period_id)->toBe($next->id)
        ->and($registration->graduation_period_id)->toBe($this->period->id)
        ->and($registration->execution_period_id)->toBeNull()
        ->and($docs->fresh()->outcome_academic_period_id)->toBeNull();
    $this->get(($this->url)('index'))->assertOk()->assertSee($registration->student_number)->assertDontSee($docs->student_number);
    $this->get(route('dashboard'))->assertOk()->assertSee('Pengingat Pelaksanaan Yudisium');
    $this->get(route('dashboard'))->assertOk()->assertDontSee('Pengingat Pelaksanaan Yudisium');
    $this->post(route('admin.graduation-periods.store'), [
        'name' => 'Periode pertama tujuan', 'academic_period_id' => $next->id,
        'open_at' => now()->format('Y-m-d\TH:i'), 'close_at' => now()->addDay()->format('Y-m-d\TH:i'),
        'revision_open_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'revision_close_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
    ])->assertSessionHasNoErrors();
    $first = GraduationPeriod::where('academic_period_id', $next->id)->sole();
    expect($registration->fresh()->execution_period_id)->toBe($first->id);
    ($this->decide)($registration, 'passed')->assertSessionHasErrors('execution');
    ($this->open)($first);
    ($this->decide)($registration, 'passed')->assertSessionHasNoErrors();
    expect($registration->fresh()->execution_result)->toBe('passed');
    $this->post(route('academic_periods.activate', $this->semester))->assertRedirect();
    expect($registration->fresh()->outcome_academic_period_id)->toBe($next->id);
});

test('lecturers cannot use the new menu or endpoints even with review permission', function () {
    $viewer = User::factory()->create(['status' => 'active']);
    $viewer->assignRole(Role::findOrCreate('Pelaksana'));
    $viewer->givePermissionTo('graduation_registration_review');
    $this->actingAs($viewer)->get(route('dashboard'))->assertOk()
        ->assertDontSee('href="'.($this->url)('index').'"', false);
    $this->get(($this->url)('index'))->assertForbidden();
    $this->get(($this->url)('export'))->assertForbidden();
    $this->get(($this->url)('show', $this->participant))->assertForbidden();
    $this->get(($this->url)('settings'))->assertForbidden();
    $this->patch(($this->url)('note', $this->participant), ['version' => 0, 'notes' => 'Catatan'])->assertForbidden();
    $this->post(($this->url)('undo', $this->participant), ['version' => 0])->assertForbidden();
    ($this->decide)($this->participant, 'failed')->assertForbidden();
});

test('a verified lecturer with the special action can only read their program in the active execution semester', function () {
    $own = $this->participant;
    $other = ($this->makeParticipant)('1202200556');
    $other->update(['study_program' => 'Sistem Informasi']);
    $prior = AcademicPeriod::create(['year' => '2025/2026', 'semester' => 2, 'label' => 'Semester lalu',
        'start_date' => '2026-02-01', 'end_date' => '2026-07-31']);
    $pastPeriod = ($this->makePeriod)($prior, 'Periode lalu');
    $historical = ($this->makeParticipant)('1202200557');
    $historical->update(['graduation_period_id' => $pastPeriod->id]);
    $carried = ($this->makeParticipant)('1202200558');
    $carried->forceFill([
        'graduation_period_id' => $pastPeriod->id,
        'outcome_academic_period_id' => $this->semester->id,
        'execution_period_id' => $this->period->id,
    ])->save();
    ($this->open)($this->period);
    $this->patch(($this->url)('note', $own), ['version' => 0, 'notes' => 'Catatan rahasia panitia'])->assertRedirect();

    $viewer = User::factory()->create(['status' => 'active']);
    $viewer->assignRole(Role::findOrCreate('Pelaksana'));
    $viewer->givePermissionTo(Permission::findOrCreate('graduation_registration_view_execution'));
    Lecturer::create(['lecturer_code' => 'DPL', 'name' => 'Dosen pelaksana', 'email_domain' => $viewer->email,
        'study_program' => 'S1 Informatika - Kampus Surabaya']);
    $this->actingAs($viewer)->get(route('dashboard'))->assertOk()
        ->assertSee('href="'.($this->url)('index').'"', false)
        ->assertDontSee('href="'.route('admin.graduation-registrations.index').'"', false);
    $this->get(($this->url)('index', ['academic_period' => 'all', 'study_program' => 'Sistem Informasi', 'per_page' => 'all']))
        ->assertOk()->assertSee($own->student_number)->assertSee($carried->student_number)
        ->assertDontSee($other->student_number)->assertDontSee($historical->student_number)
        ->assertDontSee('Catatan rahasia panitia')->assertDontSee('Kelola Pelaksanaan')->assertDontSee('Export Excel')
        ->assertDontSee('name="academic_period"', false)->assertDontSee('name="study_program"', false);
    $this->get(($this->url)('show', $own))->assertOk()->assertSee('Hasil Yudisium')
        ->assertDontSee('Catatan rahasia panitia')->assertDontSee('Tinjau pendaftaran')
        ->assertDontSee('Keputusan Pelaksanaan')->assertDontSee('Riwayat status');
    $this->get(($this->url)('show', $carried))->assertOk();
    $this->get(($this->url)('show', $other))->assertNotFound();
    $this->get(($this->url)('show', $other->id))->assertNotFound()->assertHeaderMissing('Location');
    $this->get(($this->url)('show', $historical))->assertNotFound();
    $this->get(($this->url)('export'))->assertForbidden();
    $this->get(($this->url)('settings'))->assertForbidden();
    $this->put(($this->url)('settings.update', $this->period))->assertForbidden();
    $this->patch(($this->url)('note', $own), ['version' => 1, 'notes' => 'Ubah catatan'])->assertForbidden();
    $this->post(($this->url)('undo', $own), ['version' => 1])->assertForbidden();
    ($this->decide)($own, 'failed')->assertForbidden();

    $this->semester->update(['is_active' => false]);
    $this->get(($this->url)('index'))->assertOk()->assertDontSee($own->student_number)->assertDontSee($carried->student_number);
    $this->get(($this->url)('show', $own))->assertNotFound();
});

test('bulk outcomes roll back on a stale participant and revisions must be resolved before passing', function () {
    $second = ($this->makeParticipant)('1202200557');
    ($this->open)($this->period);
    $this->postJson(($this->url)('outcomes'), [
        'result' => 'failed', 'ids' => [$this->participant->id, $second->id],
        'versions' => [$this->participant->id => 0, $second->id => 9],
    ])->assertConflict();
    expect($this->participant->fresh()->execution_result)->toBe('pending');
    ($this->decide)($second, 'pending', 'documents')->assertSessionHasNoErrors();
    $second->update(['status' => 'needs_review']);
    ($this->decide)($second, 'passed')->assertUnprocessable();
    expect($second->fresh()->execution_pending_reason)->toBe('documents');
});

test('a failed participant can start a new draft in the next registration period only', function () {
    ($this->open)($this->period);
    ($this->decide)($this->participant, 'failed')->assertSessionHasNoErrors();
    $next = ($this->makePeriod)($this->semester, 'Yudisium II');
    $student = User::factory()->create(['status' => 'active', 'username' => $this->participant->student_number]);
    $student->givePermissionTo(Permission::findOrCreate('graduation_registration_create'));
    $data = ['student_phone' => '081234567890', 'parent_phone' => '081234567891'];
    $this->actingAs($student)->postJson(route('graduation-drafts.store'), $data + ['graduation_period_id' => $this->period->id])
        ->assertUnprocessable()->assertJsonValidationErrors('graduation_period_id');
    $this->postJson(route('graduation-drafts.store'), $data + ['graduation_period_id' => $next->id])->assertCreated();
    $this->actingAs($this->admin)->postJson(($this->url)('undo', $this->participant), ['version' => 1])->assertConflict();
});

test('waiting for documents can pass after the student resubmits and is approved again', function () {
    $registration = $this->participant;
    ($this->open)($this->period);
    ($this->decide)($registration, 'pending', 'documents')->assertSessionHasNoErrors();
    ($this->decide)($registration, 'passed')->assertUnprocessable();
    $registration->logAction('resubmitted', 'needs_review', 'submitted', null, null);
    ($this->decide)($registration, 'passed')->assertSessionHasNoErrors();
    expect($registration->fresh()->execution_result)->toBe('passed');
});

test('execution notes stay private from student history and detail', function () {
    $registration = $this->participant;
    ($this->open)($this->period);
    $this->patch(($this->url)('note', $registration), ['version' => 0, 'notes' => 'Catatan internal pelaksanaan'])->assertRedirect();
    $owner = User::factory()->create(['status' => 'active', 'username' => $registration->student_number]);
    $owner->givePermissionTo(Permission::findOrCreate('graduation_registration_read'));
    $this->actingAs($owner)->get(route('graduation-registrations.show', $registration))->assertOk()
        ->assertDontSee('Catatan internal pelaksanaan');
    $this->get(route('graduation-registrations.history', $registration))->assertOk()
        ->assertDontSee('Catatan internal pelaksanaan');
    $this->get(($this->url)('show', $registration))->assertForbidden();
});
