<?php

use App\Models\Lecturer;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->actor = User::factory()->create([
        'status' => 'active',
        'auth_source' => 'manual',
        'must_change_password' => false,
    ]);

    foreach (['lecturer_read', 'lecturer_create', 'lecturer_update', 'lecturer_delete'] as $permission) {
        $this->actor->givePermissionTo(
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web'])
        );
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($this->actor);
});

test('create page renders active_status and employment_status dropdowns with expected options', function () {
    $response = $this->get(route('lecturers.create'));

    $response->assertOk()
        ->assertSee('<select name="active_status"', false)
        ->assertSee('<select name="employment_status"', false)
        ->assertSee('Aktif')
        ->assertSee('Tidak Aktif')
        ->assertSee('Profesional')
        ->assertSee('Tetap')
        ->assertSee('Dosen Luar Biasa');
});

test('can store lecturer with valid dropdown values', function (string $activeStatus, string $employmentStatus, string $code) {
    $this->post(route('lecturers.store'), [
        'name' => 'Dosen Uji ' . $code,
        'lecturer_code' => $code,
        'active_status' => $activeStatus,
        'employment_status' => $employmentStatus,
        'study_program' => 'Informatika',
        'email_domain' => strtolower($code) . '@telkomuniversity.ac.id',
    ])->assertRedirect(route('lecturers.index'));

    $lecturer = Lecturer::where('lecturer_code', $code)->firstOrFail();
    expect($lecturer->active_status)->toBe($activeStatus)
        ->and($lecturer->employment_status)->toBe($employmentStatus);
})->with([
    ['Aktif', 'Profesional', 'PRF'],
    ['Tidak Aktif', 'Tetap', 'TTP'],
    ['Aktif', 'Dosen Luar Biasa', 'DLB'],
]);

test('store rejects invalid active_status or employment_status values', function () {
    $this->post(route('lecturers.store'), [
        'name' => 'Dosen Invalid',
        'lecturer_code' => 'INV',
        'active_status' => 'Cuti',
        'employment_status' => 'Magang',
    ])->assertSessionHasErrors(['active_status', 'employment_status']);

    expect(Lecturer::where('lecturer_code', 'INV')->exists())->toBeFalse();
});

test('edit preserves legacy production status values while rejecting arbitrary new invalid values', function () {
    $legacy = Lecturer::create([
        'name' => 'Dosen Lama Production',
        'lecturer_code' => 'LGC',
        'active_status' => 'AKTIF',
        'employment_status' => 'LB',
        'study_program' => 'Teknik Informatika',
        'email_domain' => 'lama@telkomuniversity.ac.id',
    ]);

    // Halaman edit menampilkan nilai lama sebagai opsi fallback agar tidak tertimpa kosong
    $this->get(route('lecturers.edit', $legacy))
        ->assertOk()
        ->assertSee('AKTIF (Nilai Lama)')
        ->assertSee('LB (Nilai Lama)')
        ->assertSee('Teknik Informatika (Nilai Lama)');

    // Update field lain tetap diizinkan tanpa merusak nilai lama
    $this->put(route('lecturers.update', $legacy), [
        'name' => 'Dosen Lama Production Updated',
        'lecturer_code' => 'LGC',
        'active_status' => 'AKTIF',
        'employment_status' => 'LB',
        'study_program' => 'Teknik Informatika',
        'email_domain' => 'baru@telkomuniversity.ac.id',
    ])->assertRedirect(route('lecturers.index'));

    $legacy->refresh();
    expect($legacy->name)->toBe('Dosen Lama Production Updated')
        ->and($legacy->active_status)->toBe('AKTIF')
        ->and($legacy->employment_status)->toBe('LB')
        ->and($legacy->email_domain)->toBe('baru@telkomuniversity.ac.id');

    // Nilai baru yang tidak valid tetap ditolak
    $this->put(route('lecturers.update', $legacy), [
        'name' => 'Dosen Lama Production Updated',
        'lecturer_code' => 'LGC',
        'active_status' => 'Ngawur',
        'employment_status' => 'Kontrak Tidak Valid',
    ])->assertSessionHasErrors(['active_status', 'employment_status']);

    // Migrasi ke nilai dropdown standar baru berhasil
    $this->put(route('lecturers.update', $legacy), [
        'name' => 'Dosen Lama Production Updated',
        'lecturer_code' => 'LGC',
        'active_status' => 'Tidak Aktif',
        'employment_status' => 'Dosen Luar Biasa',
        'study_program' => 'Informatika',
    ])->assertRedirect(route('lecturers.index'));

    $legacy->refresh();
    expect($legacy->active_status)->toBe('Tidak Aktif')
        ->and($legacy->employment_status)->toBe('Dosen Luar Biasa');
});

test('index search combined with prodi and employment_status filter does not leak mismatched records', function () {
    Lecturer::create([
        'name' => 'Andi Pratama',
        'lecturer_code' => 'AND1',
        'study_program' => 'Informatika',
        'employment_status' => 'Tetap',
        'active_status' => 'Aktif',
    ]);
    Lecturer::create([
        'name' => 'Andi Wijaya',
        'lecturer_code' => 'AND2',
        'study_program' => 'Sistem Informasi',
        'employment_status' => 'Profesional',
        'active_status' => 'Aktif',
    ]);

    $this->get(route('lecturers.index', [
        'search' => 'Andi',
        'prodi' => 'Informatika',
        'status_kepegawaian' => 'Tetap',
    ]))
        ->assertOk()
        ->assertSee('Andi Pratama')
        ->assertDontSee('Andi Wijaya');
});

test('show page distinguishes inactive badge and respects lecturer_update permission', function () {
    $inactiveLecturer = Lecturer::create([
        'name' => 'Dosen Nonaktif',
        'lecturer_code' => 'NON',
        'active_status' => 'Tidak Aktif',
        'employment_status' => 'Profesional',
    ]);

    $this->get(route('lecturers.show', $inactiveLecturer))
        ->assertOk()
        ->assertSee('Tidak Aktif')
        ->assertSee('bg-slate-900/50')
        ->assertSee(route('lecturers.edit', $inactiveLecturer->id));

    $this->actor->revokePermissionTo('lecturer_update');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->get(route('lecturers.show', $inactiveLecturer))
        ->assertOk()
        ->assertDontSee(route('lecturers.edit', $inactiveLecturer->id));
});
