<?php

use App\Models\AcademicPeriod;
use App\Models\Lecturer;
use App\Models\SidangTaPeriod;
use App\Models\SidangTaRegistration;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $actor = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $admin = Role::findOrCreate('admin', 'web');
    $admin->givePermissionTo(Permission::findOrCreate('sidang_ta_registration_review', 'web'));
    $actor->assignRole($admin);
    $this->actingAs($actor);

    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Semester Uji',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $this->makePeriod = fn ($name) => SidangTaPeriod::create([
        'name' => $name, 'is_active' => true, 'open_at' => now()->subDay(), 'close_at' => now()->addDay(),
        'academic_period_id' => $semester->id,
    ])->fresh();
    $this->period = ($this->makePeriod)('Periode Validasi');
    $this->register = fn ($period, $nim) => SidangTaRegistration::create([
        'sidang_ta_period_id' => $period->id, 'student_number' => $nim, 'student_name' => 'Mahasiswa Uji',
        'study_program' => 'S1 Informatika - Kampus Surabaya',
        'student_phone' => '081234567890', 'parent_phone' => '081234567891',
        'graduation_payment_date' => today(), 'diploma_biodata_accurate' => true,
        'status' => 'submitted', 'submitted_at' => now(),
        'academic_snapshot' => ['admission' => ['eprt' => ['mode' => 'automatic']]],
    ])->fresh();
    $this->registration = ($this->register)($this->period, '105001');
});

test('statement validation accepts a larger review page and keeps a bounded bulk request', function () {
    $registrations = [$this->registration->getRouteKey()];
    foreach (range(2, 20) as $index) {
        $registrations[] = ($this->register)($this->period, (string) (105000 + $index))->getRouteKey();
    }
    $action = route('admin.sidang-ta-registrations.statement-validation.update');
    $this->post($action, ['registrations' => $registrations, 'validation_status' => 'validated'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(SidangTaRegistration::whereIn('public_id', $registrations)->where('statement_validation_status', 'validated')->count())->toBe(20);

    $this->postJson($action, ['registrations' => array_map(fn () => (string) \Illuminate\Support\Str::uuid(), range(1, 101)),
        'validation_status' => 'pending'])->assertUnprocessable()->assertJsonValidationErrors('registrations');
});

test('admin can change statement validation inline or in bulk without changing review status', function () {
    $second = ($this->register)($this->period, '105002');
    DB::table('sidang_ta_registrations')->where('id', $this->registration->id)->update(['updated_at' => now()->subDay()]);
    $reviewTimestamp = $this->registration->fresh()->getRawOriginal('updated_at');
    $this->get(route('admin.sidang-ta-registrations.index', ['period' => $this->period->getRouteKey()]))
        ->assertOk()->assertSee('Validasi Surat Pernyataan')->assertSee('Belum validasi');

    $route = route('admin.sidang-ta-registrations.statement-validation.update');
    $this->post($route, ['registrations' => [$this->registration->getRouteKey()], 'validation_status' => 'pending'])
        ->assertSessionHasNoErrors();
    expect($this->registration->fresh()->statement_validation_status)->toBe('pending');

    $this->post($route, ['registrations' => [$this->registration->getRouteKey(), $second->getRouteKey()], 'validation_status' => 'validated'])
        ->assertSessionHasNoErrors();
    expect($this->registration->fresh()->statement_validation_status)->toBe('validated')
        ->and($second->fresh()->statement_validation_status)->toBe('validated')
        ->and($this->registration->fresh()->status)->toBe('submitted')
        ->and($this->registration->fresh()->getRawOriginal('updated_at'))->toBe($reviewTimestamp);

    $this->post($route, ['registrations' => [$second->getRouteKey(), 'ea22a837-e64c-45bb-ad39-359398a30c74'], 'validation_status' => 'unvalidated'])
        ->assertSessionHasErrors('registrations');
    expect($second->fresh()->statement_validation_status)->toBe('validated');
});

test('statement import uses only NIM and Status, reports row issues, and scopes changes to the selected period', function () {
    $archived = ($this->register)(($this->makePeriod)('Periode Lain'), '105001');
    $second = ($this->register)($this->period, '105002');
    $third = ($this->register)($this->period, '105003');
    $duplicate = ($this->register)($this->period, '105006');
    DB::table('sidang_ta_registrations')->where('id', $this->registration->id)->update(['updated_at' => now()->subDay()]);
    $reviewTimestamp = $this->registration->fresh()->getRawOriginal('updated_at');
    $path = tempnam(sys_get_temp_dir(), 'ta-statement-');
    try {
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Rekap');
        foreach ([
            ['NIM', 'Nama', 'Status'],
            [105001, '=IGNORED()', 'Sudah'],
            [],
            [105002, '', 'Pending'],
            [105003, '', 'Belum'],
            [105001, '', ''],
            [105004, '', 'Sudah'],
            [105005, '', 'Salah'],
            [105006, '', 'Sudah'],
            [105006, '', 'Pending'],
        ] as $values) {
            $writer->addRow(Row::fromValues($values));
        }
        $formulaRow = Row::fromValues([105001, '', 'Belum']);
        $formulaRow->setCellAtIndex(new FormulaCell('="Belum"', null), 2);
        $writer->addRow($formulaRow);
        $writer->close();
        $file = new UploadedFile($path, 'validasi.xlsx', null, null, true);
        $this->post(route('admin.sidang-ta-registrations.statement-validation.import'), [
            'period' => $this->period->getRouteKey(), 'file' => $file,
        ])->assertSessionHasNoErrors()->assertSessionHas('statement_validation_import', function ($result) {
            return $result['processed'] === 3 && array_column($result['skipped'], 'row') === [6]
                && array_column($result['errors'], 'row') === [7, 8, 9, 10, 11];
        });
        $this->get(route('admin.sidang-ta-registrations.index'))->assertOk()
            ->assertSee('Hasil Impor Validasi Surat Pernyataan')->assertSee('Baris 7')->assertSee('NIM 105004');
    } finally {
        unlink($path);
    }

    expect($this->registration->fresh()->statement_validation_status)->toBe('validated')
        ->and($this->registration->fresh()->getRawOriginal('updated_at'))->toBe($reviewTimestamp)
        ->and($second->fresh()->statement_validation_status)->toBe('pending')
        ->and($third->fresh()->statement_validation_status)->toBe('unvalidated')
        ->and($duplicate->fresh()->statement_validation_status)->toBe('unvalidated')
        ->and($archived->fresh()->statement_validation_status)->toBe('unvalidated');
});

test('a lecturer with program access cannot see, change or import statement validation', function () {
    $lecturer = User::factory()->create(['status' => 'active', 'auth_source' => 'sso', 'must_change_password' => false]);
    $role = Role::findOrCreate('Pelaksana');
    $role->syncPermissions([Permission::findOrCreate('sidang_ta_registration_view_program', 'web')]);
    $lecturer->assignRole($role);
    Lecturer::create([
        'lecturer_code' => 'SSC01', 'name' => 'Dosen Uji', 'email_domain' => $lecturer->email,
        'study_program' => 'Informatika',
    ]);
    $this->actingAs($lecturer)->get(route('admin.sidang-ta-registrations.index'))
        ->assertOk()->assertViewHas('canReview', false)->assertSee('105001')->assertDontSee('Validasi Surat Pernyataan');
    foreach (['update', 'import'] as $action) {
        $this->post(route('admin.sidang-ta-registrations.statement-validation.'.$action))->assertForbidden();
    }

    $role->givePermissionTo('sidang_ta_registration_review');
    $otherProgram = ($this->register)($this->period, '105099');
    $otherProgram->update(['study_program' => 'Desain Komunikasi Visual']);
    $this->actingAs($lecturer->fresh())->get(route('admin.sidang-ta-registrations.index'))
        ->assertOk()->assertViewHas('canReview', false)->assertSee('105001')->assertDontSee('105099')
        ->assertDontSee('Validasi Surat Pernyataan');
    $this->get(route('admin.sidang-ta-registrations.show', $otherProgram))->assertForbidden();
    $this->post(route('admin.sidang-ta-registrations.statement-validation.update'))->assertForbidden();
    $this->post(route('admin.sidang-ta-execution.bulk-outcome'))->assertForbidden();
});

test('selecting the lecturer role removes access even for an account that is also an admin', function () {
    $actor = auth()->user();
    $role = Role::findOrCreate('Pelaksana');
    $role->syncPermissions([Permission::findOrCreate('sidang_ta_registration_view_program', 'web')]);
    $actor->assignRole($role);
    $this->withSession(['active_role' => 'Pelaksana']);

    foreach (['update', 'import'] as $action) {
        $this->post(route('admin.sidang-ta-registrations.statement-validation.'.$action))->assertForbidden();
    }
    $this->get(route('admin.sidang-ta-registrations.statement-validation.template'))->assertForbidden();
});

test('the statement validation template downloads with the valid headers and a synthetic row', function () {
    $result = $this->get(route('admin.sidang-ta-registrations.statement-validation.template'))
        ->assertOk()->assertDownload('Template_Validasi_Surat_Pernyataan.xlsx');
    $path = tempnam(sys_get_temp_dir(), 'ta-validation-template-');
    $reader = new Reader;
    try {
        file_put_contents($path, $result->streamedContent());
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            expect($rows)->toBe([['NIM', 'Status'], ['0000000000', 'Pending']]);
        }
    } finally {
        $reader->close();
        unlink($path);
    }
});

test('one bulk action updates review and statement statuses atomically and checks row versions', function () {
    $second = ($this->register)($this->period, '105002');
    $url = route('admin.sidang-ta-registrations.statement-validation.update');
    $ids = [$this->registration->public_id, $second->public_id];
    $data = [
        'registrations' => $ids,
        'versions' => [$ids[0] => $this->registration->lock_version, $ids[1] => $second->lock_version],
        'status' => 'rejected', 'review_notes' => 'Berkas tidak sesuai.',
        'validation_status' => 'pending',
    ];
    $this->postJson($url, array_replace($data, ['versions' => array_replace($data['versions'], [$ids[1] => 999])]))
        ->assertConflict();
    expect($this->registration->fresh()->status)->toBe('submitted')
        ->and($this->registration->fresh()->statement_validation_status)->toBe('unvalidated')
        ->and($this->registration->logs()->count())->toBe(0);
    $this->postJson($url, $data)->assertRedirect();
    foreach ([$this->registration, $second] as $registration) {
        expect($registration->fresh()->status)->toBe('rejected')
            ->and($registration->fresh()->statement_validation_status)->toBe('pending')
            ->and($registration->logs()->latest('id')->firstOrFail()->notes)->toBe('Berkas tidak sesuai.');
    }
    $this->postJson($url, ['registrations' => [$ids[0]], 'versions' => [$ids[0] => $this->registration->fresh()->lock_version],
        'status' => 'submitted'])->assertRedirect();
    expect($this->registration->fresh()->status)->toBe('submitted')
        ->and($this->registration->fresh()->statement_validation_status)->toBe('pending');
});
