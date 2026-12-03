<?php

use App\Models\GraduationRegistration;
use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use App\Support\SidangTaMeetRequirements;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\YudisiumSidangTaEvidence;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    Permission::findOrCreate('graduation_registration_view_program');
    Permission::findOrCreate('graduation_registration_review');
    $role = Role::findOrCreate('Pelaksana');
    $role->givePermissionTo('graduation_registration_view_program');
    $this->viewer = User::factory()->create(['email' => 'dosen-yudisium@kampus.test', 'status' => 'active']);
    $this->viewer->assignRole($role);
    $this->lecturer = Lecturer::create(['name' => 'Dosen Yudisium', 'lecturer_code' => 'DYDS',
        'email_domain' => ' DOSEN-YUDISIUM@KAMPUS.TEST ', 'study_program' => 'Informatika']);

    $this->createRegistration = fn (string $nim, string $program, int $version = 2, string $status = 'submitted') => GraduationRegistration::forceCreate([
        'student_number' => $nim, 'student_name' => 'Mahasiswa '.$nim, 'study_program' => $program,
        'graduation_period' => 'Yudisium Uji', 'status' => $status, 'requirements_version' => $version,
        'review_notes' => 'Catatan review untuk dosen', 'lock_version' => 0,
        'academic_snapshot' => ['checks' => [], 'eprt' => ['mode' => 'automatic']],
    ]);
    $this->own = ($this->createRegistration)('1342300001', 'S1 Informatika - Kampus Surabaya');
    $this->foreign = ($this->createRegistration)('1342300002', 'S1 Sistem Informasi - Kampus Surabaya');
    $this->draft = ($this->createRegistration)('1342300003', 'S1 Informatika - Kampus Surabaya', 1, 'draft');
    $this->legacy = ($this->createRegistration)('1342300004', 'Informatika', 1);
    $this->attach = function ($registration) {
        $disk = (int) $registration->requirements_version === 2 ? 'local' : 'public';
        $path = 'graduation/read/'.$registration->id.'.pdf';
        Storage::disk($disk)->put($path, '%PDF-1.4 test');

        return $registration->documents()->forceCreate([
            'document_type' => 'approval_sheet', 'file_name' => 'pengesahan.pdf', 'file_path' => $path,
            'file_type' => 'pdf', 'file_size' => 13, 'storage_disk' => $disk, 'status' => 'rejected',
            'notes' => 'Perbaiki lembar pengesahan',
        ]);
    };

    $this->actingAs($this->viewer);
});

test('lecturer sees counts and applications for their program with read-only tools', function () {
    $this->get(route('admin.graduation-registrations.index', ['academic_period' => 'invalid', 'period_scope' => 'invalid', 'study_program' => $this->foreign->study_program]))
        ->assertOk()->assertSee($this->own->student_number)->assertDontSee($this->foreign->student_number)
        ->assertDontSee($this->draft->student_number)->assertSee($this->legacy->student_number)
        ->assertDontSee('name="study_program"', false)->assertDontSee('Export Excel')->assertDontSee('Kelola periode')
        ->assertDontSee('name="academic_period"', false)->assertDontSee('name="period_scope"', false)
        ->assertSee('name="period"', false)->assertViewHas('filters', [])
        ->assertViewHas('counts', fn (array $counts) => $counts['total'] === 2);

    $document = ($this->attach)($this->own);
    $this->get(route('admin.graduation-registrations.show', $this->own))
        ->assertOk()->assertSee('Perbaiki lembar pengesahan')->assertSee('Catatan review untuk dosen')
        ->assertDontSee('Simpan penilaian dokumen')->assertDontSee('Minta Revisi');
    $this->get(route('graduation-registration-documents.preview', $document))->assertOk();
    $this->get(route('graduation-registration-documents.download', $document))->assertOk();
    $this->get(route('admin.graduation-registrations.show', $this->legacy))->assertOk()->assertDontSee('Checklist Validasi Tambahan Admin');
});

test('scoped reader cannot access another program or draft or use reviewer actions', function () {
    foreach ([$this->foreign, $this->draft] as $registration) {
        $this->get(route('admin.graduation-registrations.show', $registration))->assertForbidden();
        $document = ($this->attach)($registration);
        $this->get(route('graduation-registration-documents.preview', $document))->assertForbidden();
        $this->get(route('graduation-registration-documents.download', $document))->assertForbidden();
    }

    $document = ($this->attach)($this->own);
    $this->get(route('admin.graduation-registrations.export'))->assertForbidden();
    $this->get(route('admin.graduation-periods.index'))->assertForbidden();
    foreach (['review', 'plagiarism', 'cancel-approval', 'reopen'] as $action) {
        $this->post(route('admin.graduation-registrations.'.$action, $this->own))->assertForbidden();
    }
    $this->post(route('graduation-registration-documents.review', $document))->assertForbidden();
});

test('identity matching requires a unique lecturer email and a study program', function () {
    Lecturer::create(['name' => 'Dosen Ganda', 'lecturer_code' => 'DYD2', 'email_domain' => $this->viewer->email,
        'study_program' => 'Informatika']);
    $this->get(route('admin.graduation-registrations.index'))->assertForbidden();

    Lecturer::where('lecturer_code', 'DYD2')->delete();
    $this->lecturer->update(['study_program' => '-']);
    $this->get(route('admin.graduation-registrations.index'))->assertForbidden();
});

test('scoped lecturer sees a TA waiver only when referenced by a submission in their program', function () {
    $makeWaiver = function (GraduationRegistration $registration) {
        $student = Student::create(['student_number' => $registration->student_number, 'name' => $registration->student_name,
            'academic_year' => 2022, 'study_program' => $registration->study_program]);
        $waiver = YudisiumSidangTaEvidence::document(YudisiumSidangTaEvidence::registration($student), SidangTaMeetRequirements::WAIVER)->fresh();
        Storage::disk('local')->put($waiver->file_path, '%PDF-1.4 test');

        return $waiver;
    };
    $ownWaiver = $makeWaiver($this->own);
    $foreignWaiver = $makeWaiver($this->foreign);
    $this->get(route('graduation-ta-waivers.preview', $ownWaiver))->assertForbidden();
    foreach ([[$this->own, $ownWaiver], [$this->foreign, $foreignWaiver]] as [$registration, $waiver]) {
        $registration->forceFill(['academic_snapshot' => ['ta_waiver' => ['public_id' => $waiver->public_id]]])->save();
    }
    $this->get(route('graduation-ta-waivers.preview', $ownWaiver))->assertOk();
    $this->get(route('graduation-ta-waivers.preview', $foreignWaiver))->assertForbidden();
});

test('full reviewer retains all programs and decision tools', function () {
    $reviewer = User::factory()->create(['status' => 'active']);
    $reviewer->givePermissionTo('graduation_registration_review');
    $this->actingAs($reviewer)->get(route('admin.graduation-registrations.index', ['academic_period' => 'all']))
        ->assertOk()->assertSee($this->own->student_number)->assertSee($this->foreign->student_number)
        ->assertSee('name="study_program"', false)->assertSee('name="academic_period"', false)
        ->assertSee('name="period_scope"', false)->assertSee('Export Excel')->assertSee('Kelola periode');
    $this->get(route('admin.graduation-registrations.show', $this->foreign))->assertOk()->assertSee('Minta Revisi');
});

test('ordinary read and update grants require ownership on legacy student routes', function () {
    $role = Role::findByName('Pelaksana');
    $role->syncPermissions([
        Permission::findOrCreate('graduation_registration_read'),
        Permission::findOrCreate('graduation_registration_update'),
    ]);
    $this->actingAs($this->viewer->fresh());
    $registration = ($this->createRegistration)('1342300005', 'Informatika', 1, 'needs_review');
    $document = ($this->attach)($registration);
    $this->get(route('graduation-registrations.show', $registration))->assertForbidden();
    $this->get(route('graduation-registrations.edit', $registration))->assertForbidden();
    $this->putJson(route('graduation-registrations.update', $registration))->assertForbidden();
    $this->get(route('graduation-registration-documents.preview', $document))->assertForbidden();
    $this->get(route('graduation-registration-documents.download', $document))->assertForbidden();
    $this->postJson(route('graduation-registrations.sync-campus-data', $registration))->assertForbidden();
    $this->delete(route('graduation-registration-documents.destroy', $document))->assertForbidden();
    Storage::disk('public')->assertExists($document->file_path);

    $owner = User::factory()->create(['status' => 'active']);
    $owner->givePermissionTo(['graduation_registration_read', 'graduation_registration_update']);
    Student::create(['student_number' => $registration->student_number, 'name' => $registration->student_name,
        'email' => $owner->email, 'academic_year' => 2022, 'study_program' => 'Informatika']);
    $this->actingAs($owner)->get(route('graduation-registration-documents.preview', $document))->assertOk();
    $this->delete(route('graduation-registration-documents.destroy', $document))->assertRedirect();
    Storage::disk('public')->assertMissing($document->file_path);
});
