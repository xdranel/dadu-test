<?php

use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

test('admin can see active period countdown banner on graduation registration index', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'graduation_registration_review', 'guard_name' => 'web']));

    // Create an active period that closes tomorrow
    $activePeriod = GraduationPeriod::create([
        'name' => 'Pendaftaran Yudisium Periode 3',
        'open_at' => now()->subDay(),
        'close_at' => now()->addDay(),
        'is_active' => true,
        'description' => 'Test period',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.graduation-registrations.index'));

    $response->assertOk();
    $response->assertSee('Pendaftaran Yudisium Periode 3');
    $response->assertSee('data-period-countdown', false)->assertSee('Kelola periode');
});

test('countdown banner is not visible if there is no active period', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'graduation_registration_review', 'guard_name' => 'web']));

    // No active period is created

    $response = $this->actingAs($admin)
        ->get(route('admin.graduation-registrations.index'));

    $response->assertOk();
    $response->assertDontSee('data-period-countdown', false);
});

test('countdown banner shows expired status when active period is closed', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'graduation_registration_review', 'guard_name' => 'web']));

    // Create an active period that closed yesterday
    $activePeriod = GraduationPeriod::create([
        'name' => 'Pendaftaran Yudisium Periode 3',
        'open_at' => now()->subDays(2),
        'close_at' => now()->subDay(),
        'is_active' => true,
        'description' => 'Closed test period',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.graduation-registrations.index'));

    $response->assertOk();
    $response->assertSee('Pendaftaran Yudisium Periode 3');
    $response->assertSee('Ditutup');
});

test('student can view graduation registration history table', function () {
    $student = User::factory()->create();
    $student->assignRole('mahasiswa');
    Student::create(['student_number' => '1301190010', 'name' => 'Mahasiswa Sintetis', 'email' => $student->email, 'study_program' => 'Informatika', 'academic_year' => 2022, 'status' => 'Aktif']);

    $response = $this->actingAs($student)
        ->get(route('graduation-registrations.index'));

    $response->assertOk();
    $response->assertSee('Riwayat pengajuan');
    $response->assertSee('Tanggal Pengajuan');
    $response->assertSee('Status');
    $response->assertSee('Aksi');
});

test('legacy direct title change submission redirects to the versioned wizard without persisting', function () {
    $studentUser = User::factory()->create([
        'username' => '1301190001',
        'email' => 'mahasiswa@student.telkomuniversity.ac.id',
    ]);
    $studentUser->assignRole('mahasiswa');

    $activePeriod = GraduationPeriod::create([
        'name' => 'Periode 2025/2026',
        'open_at' => now()->subDay(),
        'close_at' => now()->addDay(),
        'is_active' => true,
    ]);

    $response = $this->actingAs($studentUser)
        ->post(route('graduation-registrations.store'), [
            'action' => 'submit',
            'graduation_period' => 'Periode 2025/2026',
            'student_phone' => '081234567890',
            'parent_phone' => '081987654321',
            'personal_email' => 'mahasiswa@gmail.com',
            'student_email' => 'mahasiswa@student.telkomuniversity.ac.id',
            'academic_advisor_name' => 'Dr. Dosen Wali, M.T.',
            'academic_advisor_code' => 'DDW',
            'has_title_change' => 'ya',
            'sk_update_status' => 'not_processed_laa',
            'sk_update_submission_date' => '2026-07-20',
            'thesis_title_id' => 'Pengembangan Sistem Yudisium',
            'thesis_title_en' => 'Graduation System Development',
            'tak_score' => 88,
        ]);

    $response->assertRedirect();
    $response->assertRedirect(route('graduation-registrations.create'));
    expect(GraduationRegistration::count())->toBe(0);
});

test('admin can delete graduation registration submission', function () {
    $admin = User::factory()->create();
    $permission = Permission::firstOrCreate(['name' => 'graduation_registration_review']);
    $admin->givePermissionTo($permission);
    $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'graduation_registration_delete', 'guard_name' => 'web']));

    $reg = GraduationRegistration::create([
        'student_number' => '1301200001',
        'student_name' => 'Budi Santoso',
        'graduation_period' => 'Periode 2025/2026',
        'thesis_title_id' => 'Judul Test',
        'thesis_title_en' => 'Test Title',
        'status' => 'submitted',
    ]);

    $response = $this->actingAs($admin)
        ->delete('/dashboard/admin/graduation-registrations/'.$reg->id);

    $response->assertRedirect();
    $this->assertDatabaseMissing('graduation_registrations', [
        'id' => $reg->id,
    ]);
});

test('admin can view single submission detail show view', function () {
    $admin = User::factory()->create();
    $permission = Permission::firstOrCreate(['name' => 'graduation_registration_review']);
    $admin->givePermissionTo($permission);

    $reg = GraduationRegistration::create([
        'student_number' => '1301200001',
        'student_name' => 'Budi Santoso',
        'graduation_period' => 'Periode 2025/2026',
        'thesis_title_id' => 'Judul Test',
        'thesis_title_en' => 'Test Title',
        'status' => 'submitted',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.graduation-registrations.show', $reg));

    $response->assertOk();
    $response->assertSee('Budi Santoso');
});

test('reviewer can preview document inline', function () {
    Storage::fake('public');

    $admin = User::factory()->create();
    $permission = Permission::firstOrCreate(['name' => 'graduation_registration_review']);
    $admin->givePermissionTo($permission);

    $reg = GraduationRegistration::create([
        'student_number' => '1301200001',
        'student_name' => 'Budi Santoso',
        'graduation_period' => 'Periode 2025/2026',
        'thesis_title_id' => 'Judul Test',
        'thesis_title_en' => 'Test Title',
        'status' => 'submitted',
    ]);

    $file = UploadedFile::fake()->create('test_document.pdf', 500, 'application/pdf');
    $path = $file->storeAs('graduation_documents', 'test_document.pdf', 'public');

    $doc = $reg->documents()->create([
        'document_type' => 'revision_form',
        'file_name' => 'test_document.pdf',
        'file_path' => $path,
        'file_size' => 500,
        'file_type' => 'pdf',
        'status' => 'pending',
        'uploaded_at' => now(),
    ]);

    $response = $this->actingAs($admin)
        ->get(route('graduation-registration-documents.preview', $doc));

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/pdf');
});

test('legacy generic honors upload cannot bypass the new required criterion documents', function () {
    Storage::fake('public');

    $studentUser = User::factory()->create([
        'username' => '1301190001',
        'email' => 'mahasiswa@student.telkomuniversity.ac.id',
    ]);
    $studentUser->assignRole('mahasiswa');

    $activePeriod = GraduationPeriod::create([
        'name' => 'Periode 2025/2026',
        'open_at' => now()->subDay(),
        'close_at' => now()->addDay(),
        'is_active' => true,
    ]);

    $file = UploadedFile::fake()->create('persyaratan_cumlaude.pdf', 1000, 'application/pdf');

    $response = $this->actingAs($studentUser)
        ->post(route('graduation-registrations.store'), [
            'action' => 'submit',
            'graduation_period' => 'Periode 2025/2026',
            'student_phone' => '081234567890',
            'parent_phone' => '081987654321',
            'personal_email' => 'mahasiswa@gmail.com',
            'student_email' => 'mahasiswa@student.telkomuniversity.ac.id',
            'thesis_title_id' => 'Sistem Informasi Yudisium',
            'thesis_title_en' => 'Graduation Information System',
            'honors_predicate' => 'cumlaude',
            'predicate_criteria' => 'hki',
            'predicate_umkm_partner' => 'PT Karya UMKM Mandiri',
            'predicate_document' => $file,
        ]);

    $response->assertRedirect();
    $response->assertRedirect(route('graduation-registrations.create'));
    expect(GraduationRegistration::count())->toBe(0);
});

test('admin can change review status of graduation registration', function () {
    $admin = User::factory()->create();
    $permission = Permission::firstOrCreate(['name' => 'graduation_registration_review']);
    $admin->givePermissionTo($permission);

    $reg = GraduationRegistration::create([
        'student_number' => '1301200001',
        'student_name' => 'Budi Santoso',
        'graduation_period' => 'Periode 2025/2026',
        'thesis_title_id' => 'Judul Test',
        'thesis_title_en' => 'Test Title',
        'status' => 'submitted',
    ]);

    $response = $this->actingAs($admin)
        ->post(route('admin.graduation-registrations.review', $reg), [
            'status' => 'approved',
            'review_notes' => 'Berkas lengkap dan sesuai.',
            'is_free_of_sanction' => true,
        ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('graduation_registrations', [
        'id' => $reg->id,
        'status' => 'approved',
        'review_notes' => 'Berkas lengkap dan sesuai.',
    ]);
});

test('legacy submission route redirects ineligible users to the wizard without creating a submission', function () {
    $studentUser = User::factory()->create([
        'username' => '1301199999', // Ineligible mock student number
        'email' => 'mahasiswa_ineligible@student.telkomuniversity.ac.id',
    ]);
    $studentUser->assignRole('mahasiswa');

    $activePeriod = GraduationPeriod::create([
        'name' => 'Periode 2025/2026',
        'open_at' => now()->subDay(),
        'close_at' => now()->addDay(),
        'is_active' => true,
    ]);

    $response = $this->actingAs($studentUser)
        ->post(route('graduation-registrations.store'), [
            'action' => 'submit',
            'graduation_period' => 'Periode 2025/2026',
            'student_phone' => '081234567890',
            'parent_phone' => '081987654321',
            'personal_email' => 'mahasiswa@gmail.com',
            'student_email' => 'mahasiswa_ineligible@student.telkomuniversity.ac.id',
            'thesis_title_id' => 'Judul Ineligible',
        ]);

    $response->assertRedirect(route('graduation-registrations.create'))->assertSessionHas('info');
    $this->assertDatabaseMissing('graduation_registrations', [
        'student_number' => '1301199999',
        'thesis_title_id' => 'Judul Ineligible',
    ]);
});

test('legacy yudisium attachments are moved to private storage and require authorization', function () {
    $public = Storage::fake('public');
    $private = Storage::fake('local');
    $owner = User::factory()->create(['employee_id' => '1301200042']);
    $owner->assignRole('mahasiswa');
    Student::create(['student_number' => '1301200042', 'name' => 'Pemilik Berkas',
        'email' => $owner->email, 'academic_year' => 2022, 'study_program' => 'Informatika']);
    $reader = User::factory()->create();
    $reader->givePermissionTo(Permission::findOrCreate('graduation_registration_read'));
    $reviewer = User::factory()->create();
    $reviewer->givePermissionTo(Permission::findOrCreate('graduation_registration_review'));

    $path = 'graduation_documents/bukti.pdf';
    $predicate = 'graduation_documents/predikat.pdf';
    $orphan = 'graduation_documents/lampiran-tanpa-referensi.pdf';
    $other = 'other-documents/publik.pdf';
    foreach ([$path, $predicate, $orphan, $other] as $file) {
        $public->put($file, '%PDF-1.4 '.basename($file));
    }
    $registration = GraduationRegistration::create([
        'student_number' => '1301200042', 'student_name' => 'Pemilik Berkas',
        'graduation_period' => 'Periode terdahulu', 'status' => 'submitted',
        'honors_predicate' => 'cumlaude', 'predicate_document_path' => $predicate,
        'predicate_document_name' => "Bukti predikat 'lama'.pdf",
    ]);
    $document = $registration->documents()->create([
        'document_type' => 'approval_sheet', 'file_name' => 'bukti.pdf', 'file_path' => $path,
        'file_type' => 'pdf', 'storage_disk' => 'public', 'status' => 'pending',
    ]);
    $preview = route('graduation-registration-documents.preview', $document);
    $predicatePreview = route('graduation-predicate-document.preview', $registration);
    $predicateDownload = route('graduation-predicate-document.download', $registration);

    $this->artisan('graduation:privatize-legacy-documents')->assertSuccessful();
    $this->artisan('graduation:privatize-legacy-documents')->expectsOutput('Lampiran dipindahkan: 0. Gagal: 0.')->assertSuccessful();
    expect($document->fresh()->storage_disk)->toBe('local');
    foreach ([$path, $predicate, $orphan] as $file) {
        $public->assertMissing($file);
        expect($private->get($file))->toBe('%PDF-1.4 '.basename($file));
    }
    $public->assertExists($other);

    $this->get($predicatePreview)->assertRedirect(route('login'));
    $this->actingAs($reader)->get($preview)->assertForbidden();
    $this->get($predicateDownload)->assertForbidden();
    $this->actingAs($owner)->get($predicatePreview)->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('graduation-registrations.show', $registration))->assertOk()
        ->assertSee($predicatePreview)->assertDontSee('/storage/'.$predicate);
    $this->actingAs($reviewer)->get($preview)->assertOk()->assertStreamedContent($private->get($path));
    $this->get($predicateDownload)->assertDownload();
});

test('legacy yudisium attachment migration preserves both files when checksums differ', function () {
    $public = Storage::fake('public');
    $private = Storage::fake('local');
    $path = 'graduation_documents/konflik.pdf';
    $public->put($path, 'berkas asli');
    $private->put($path, 'salinan berbeda');

    $this->artisan('graduation:privatize-legacy-documents')->expectsOutput('Lampiran dipindahkan: 0. Gagal: 1.')->assertFailed();
    expect($public->get($path))->toBe('berkas asli')->and($private->get($path))->toBe('salinan berbeda');
});
