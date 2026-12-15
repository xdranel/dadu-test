<?php

use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use App\Support\SidangTaMeetRequirements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    $this->semester = AcademicPeriod::create(['year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil 2026', 'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true]);
    $this->period = GraduationPeriod::create(['name' => 'Yudisium Aktif', 'academic_period_id' => $this->semester->id,
        'open_at' => now()->subDay(), 'close_at' => now()->addDay()]);
    $this->createRegistration = fn (string $nim, string $program, int $version = 2, string $status = 'submitted') => GraduationRegistration::forceCreate([
        'student_number' => $nim, 'student_name' => 'Mahasiswa '.$nim, 'study_program' => $program,
        'graduation_period' => 'Yudisium Uji', 'graduation_period_id' => $this->period->id, 'status' => $status, 'requirements_version' => $version,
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
        ->assertDontSee('data-doc-review-form', false)->assertDontSee('Minta Revisi');
    $this->get(route('graduation-registration-documents.preview', $document))->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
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
    foreach (['review', 'plagiarism', 'predicate', 'cancel-approval', 'reopen'] as $action) {
        $this->post(route('admin.graduation-registrations.'.$action, $this->own))->assertForbidden();
    }
    $this->post(route('graduation-registration-documents.review', $document))->assertForbidden();
});

test('public registration and document URLs retain program checks before canonical redirects', function () {
    $detail = 'admin.graduation-registrations.show';
    $preview = 'graduation-registration-documents.preview';
    $visible = ($this->attach)($this->own);
    $hidden = ($this->attach)($this->foreign);

    foreach ([[$detail, $this->own, $this->foreign], [$preview, $visible, $hidden]] as [$name, $allowed, $denied]) {
        expect(Str::isUuid($allowed->getRouteKey()))->toBeTrue();
        $this->get(route($name, $allowed))->assertOk();
        $this->get(route($name, $allowed->id))->assertRedirect(route($name, $allowed))
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route($name, $denied))->assertForbidden();
        $this->get(route($name, $denied->id))->assertForbidden()->assertHeaderMissing('Location');
        $this->get(route($name, 'invalid-public-id'))->assertNotFound();
    }

    $this->get(route('admin.graduation-registrations.index', ['period' => $this->period->public_id]))
        ->assertOk()->assertSee($this->own->student_number)->assertDontSee($this->foreign->student_number);
});

test('the public UUID migration preserves historical Yudisium relationships and timestamps', function () {
    $document = ($this->attach)($this->own);
    $legacyRows = [$this->period, $this->own, $document];
    foreach ($legacyRows as $model) {
        $model->refresh();
        DB::table($model->getTable())->where('id', $model->id)->update(['public_id' => null]);
    }

    $migration = require database_path('migrations/2026_12_15_000001_add_public_ids_to_graduation_routes.php');
    $migration->up();
    foreach ($legacyRows as $model) {
        $current = $model->fresh();
        expect(Str::isUuid($current->getRouteKey()))->toBeTrue()
            ->and($current->getRawOriginal())->toBe(array_replace($model->getRawOriginal(), [
                'public_id' => $current->public_id,
            ]));
    }

    $uuid = $this->own->fresh()->public_id;
    $migration->up();
    expect($this->own->fresh()->public_id)->toBe($uuid);
});

test('an unverified profile email does not establish a lecturer program identity', function () {
    $this->viewer->forceFill(['email_verified_at' => null])->save();

    $this->actingAs($this->viewer)->get(route('admin.graduation-registrations.show', $this->own))->assertForbidden();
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

    $this->semester->update(['is_active' => false]);
    $this->get(route('graduation-ta-waivers.preview', $ownWaiver))->assertForbidden();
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

test('TA biodata preview checks the student, document type and Yudisium review scope', function () {
    $student = Student::create(['student_number' => $this->own->student_number, 'name' => $this->own->student_name,
        'academic_year' => 2022, 'study_program' => $this->own->study_program]);
    $ta = YudisiumSidangTaEvidence::registration($student);
    $ta->update(['status' => 'approved']);
    $form = YudisiumSidangTaEvidence::document($ta, 'diploma_biodata_form');
    $payment = YudisiumSidangTaEvidence::document($ta);
    foreach ([$form, $payment] as $document) {
        Storage::disk('local')->put($document->file_path, '%PDF-1.4 test');
    }
    $preview = fn ($registration, $document) => route('graduation-ta-biodata.registration-preview', [$registration, $document]);
    $this->get(route('admin.graduation-registrations.show', $this->own))->assertOk()
        ->assertSee('Biodata ijazah dari Sidang TA')
        ->assertSee('data-preview-url="'.$preview($this->own, $form).'"', false);
    $this->get($preview($this->own, $form))->assertOk();
    $this->get($preview($this->foreign, $form))->assertForbidden();
    $this->get($preview($this->own, $payment))->assertNotFound();
    $this->semester->update(['is_active' => false]);
    $this->get($preview($this->own, $form))->assertForbidden();

    $owner = User::factory()->create(['status' => 'active', 'employee_id' => $student->student_number]);
    $owner->givePermissionTo(Permission::findOrCreate('graduation_registration_read'));
    $directPreview = route('graduation-ta-biodata.preview', $form);
    $this->actingAs($owner)->get($directPreview)->assertOk();
    $stranger = User::factory()->create(['status' => 'active']);
    $stranger->givePermissionTo('graduation_registration_read');
    $this->actingAs($stranger)->get($directPreview)->assertForbidden();
    $this->get(route('graduation-registrations.history', $this->own))->assertForbidden();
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


test('lecturer yudisium excludes other semesters and unlinked legacy periods even by direct URL', function () {
    $next = AcademicPeriod::create(['year' => '2026/2027', 'semester' => 2, 'label' => 'Genap 2027', 'start_date' => '2027-02-01', 'end_date' => '2027-07-31']);
    $otherPeriod = GraduationPeriod::create(['name' => 'Yudisium semester berbeda', 'academic_period_id' => $next->id,
        'open_at' => now()->subDay(), 'close_at' => now()->addDay()]);
    $other = ($this->createRegistration)('1342300005', 'Informatika');
    $other->update(['graduation_period_id' => $otherPeriod->id]);
    $this->legacy->update(['graduation_period_id' => null, 'graduation_period' => 'Yudisium tanpa semester']);
    $this->get(route('admin.graduation-registrations.index', ['academic_period' => 'all', 'period_scope' => 'all']))->assertOk()
        ->assertSee($this->own->student_number)->assertDontSee('Yudisium semester berbeda')
        ->assertDontSee('Yudisium tanpa semester')->assertDontSee('Periode Layanan')
        ->assertViewHas('counts', fn ($counts) => $counts['total'] === 1);
    $this->get(route('admin.graduation-registrations.index', ['period' => $otherPeriod->id]))->assertOk()
        ->assertViewHas('counts', fn ($counts) => $counts['total'] === 0);
    $this->get(route('admin.graduation-registrations.show', $other))->assertForbidden();
    $this->get(route('admin.graduation-registrations.show', $this->legacy))->assertForbidden();

    $this->semester->update(['is_active' => false]);
    $next->update(['is_active' => true]);
    $this->get(route('admin.graduation-registrations.index'))->assertOk()
        ->assertSee($other->student_number)->assertDontSee($this->own->student_number);
    $this->get(route('graduation-registration-documents.preview', ($this->attach)($this->own)))->assertForbidden();
    $this->get(route('graduation-registration-documents.preview', ($this->attach)($other)))->assertOk();
});

test('pelaksana sees Akademik Kampus Telkom Surabaya instead of admin name in Yudisium status history', function () {
    $studentRole = Role::findOrCreate('mahasiswa', 'web');
    $adminRole = Role::findOrCreate('admin', 'web');
    $adminRole->givePermissionTo('graduation_registration_review');

    $studentUser = User::factory()->create(['name' => 'Budi Mahasiswa', 'status' => 'active']);
    $studentUser->assignRole($studentRole);

    $adminUser = User::factory()->create(['name' => 'Siti Admin Rahasia', 'status' => 'active']);
    $adminUser->assignRole($adminRole);

    $this->legacy->forceFill([
        'reviewed_by' => $adminUser->id,
        'reviewed_at' => now(),
    ])->save();

    $this->legacy->logs()->create([
        'action' => 'submitted',
        'from_status' => 'draft',
        'to_status' => 'submitted',
        'performed_by' => $studentUser->id,
        'performed_at' => now()->subHour(),
    ]);
    $this->legacy->logs()->create([
        'action' => 'approved',
        'from_status' => 'submitted',
        'to_status' => 'approved',
        'performed_by' => $adminUser->id,
        'performed_at' => now(),
    ]);

    $this->actingAs($this->viewer)
        ->get(route('admin.graduation-registrations.show', $this->legacy))
        ->assertOk()
        ->assertSee('Akademik Kampus Telkom Surabaya')
        ->assertSee('Budi Mahasiswa')
        ->assertDontSee('Siti Admin Rahasia');

    $this->actingAs($adminUser)
        ->get(route('admin.graduation-registrations.show', $this->legacy))
        ->assertOk()
        ->assertSee('Siti Admin Rahasia')
        ->assertSee('Budi Mahasiswa')
        ->assertDontSee('Akademik Kampus Telkom Surabaya');
});

test('legacy grants do not let a lecturer manage periods, sync applications or delete files', function () {
    $permissions = ['graduation_registration_review', 'graduation_registration_update', 'graduation_registration_delete'];
    $this->viewer->givePermissionTo(array_map(fn ($permission) => Permission::findOrCreate($permission), $permissions));
    $this->actingAs($this->viewer->fresh());

    $document = ($this->attach)($this->legacy);
    $this->postJson(route('graduation-registrations.sync-campus-data', $this->legacy))->assertForbidden();
    $this->deleteJson(route('admin.graduation-registrations.destroy', $this->legacy))->assertForbidden();
    $this->deleteJson(route('admin.graduation-registrations.destroy', $this->own))->assertForbidden();
    $this->get(route('admin.graduation-periods.index'))->assertForbidden();
    $this->putJson(route('admin.graduation-periods.update', $this->period))->assertForbidden();
    $this->get(route('admin.graduation-registrations.show', $this->legacy))->assertOk();
    expect($this->legacy->fresh())->not->toBeNull();
    Storage::disk('public')->assertExists($document->file_path);
});
