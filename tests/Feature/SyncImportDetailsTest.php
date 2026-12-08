<?php

use App\Models\SyncLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->sync88User = User::factory()->create(['status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
    foreach (['sync_execute', 'sync_read'] as $permission) {
        $this->sync88User->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($this->sync88User);
});

test('sync88_academic_upload_retains_every_note_with_student_identity_and_physical_source_position', function () {
    $rows = [];
    foreach (range(1, 12) as $n) $rows[] = ['nim' => '120228'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'nama' => 'Nama '.$n, 'total_tak' => 0];
    $source = json_encode(['selected_menus' => ['tak'], 'data' => $rows], JSON_PRETTY_PRINT);
    $this->post(route('sync.import-academic-profile'), ['json_file' => UploadedFile::fake()->createWithContent('sync88.json', $source)])
        ->assertSessionHasNoErrors()->assertRedirect(route('sync.index'));
    $log = SyncLog::latest('id')->firstOrFail();
    expect($log->issue_details)->toHaveCount(12);
    $last = $log->issue_details[11];
    expect($last)->toMatchArray(['nim' => $rows[11]['nim'], 'name' => 'Nama 12', 'record' => 12, 'path' => '$.data[11]']);
    $nimOffset = strpos($source, '"nim": "'.$rows[11]['nim'].'"');
    $rowOffset = strrpos(substr($source, 0, $nimOffset), '{');
    expect($last['line'])->toBe(substr_count(substr($source, 0, $rowOffset), "\n") + 1);
    expect($log->error_message)->toContain('Baris #11');
    $this->getJson(route('sync.logs.details', $log))->assertOk()->assertJsonCount(12, 'issues');
});

test('sync88_generic_skipped_rows_get_actionable_identity_and_source_notes', function () {
    $source = "{\n \"aaData\": [\n  {\"nim\":\"1202289999\",\"nama\":\"Belum Ada\",\"kode_matakuliah\":\"X\"},\n  {\"nama\":\"Tanpa NIM\"}\n ]\n}";
    $this->post(route('sync.import-json'), ['type' => 'attendance', 'json_file' => UploadedFile::fake()->createWithContent('sync88.json', $source)])
        ->assertSessionHasNoErrors()->assertRedirect(route('sync.index'));
    $log = SyncLog::latest('id')->firstOrFail();
    expect($log->issue_details)->toHaveCount(2);
    expect($log->issue_details[0])->toMatchArray(['nim' => '1202289999', 'name' => 'Belum Ada', 'record' => 1, 'path' => '$.aaData[0]', 'line' => 3]);
    expect($log->issue_details[0]['message'])->toContain('belum terdaftar');
    expect($log->issue_details[1]['message'])->toContain('NIM');
});

test('sync88_legacy_details_are_lazy_and_permission_guarded_while_clean_logs_say_selesai', function () {
    $hostile = '<script>alert("sync88-private")</script>';
    $log = SyncLog::create(['module' => 'academic_profile', 'status' => 'completed', 'error_message' => $hostile]);
    SyncLog::create(['module' => 'student', 'status' => 'completed']);
    $page = $this->get(route('sync.index'))->assertOk()->assertSee('Lihat catatan')->assertSee('Selesai');
    $page->assertDontSee($hostile, false)->assertDontSee('sync88-private', false);
    $this->getJson(route('sync.logs.details', $log))->assertOk()->assertJsonPath('issues.0.message', $hostile);
    $this->sync88User->revokePermissionTo('sync_read');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->getJson(route('sync.logs.details', $log))->assertForbidden();
});

test('sync88_missing_optional_fields_in_partial_import_are_not_fabricated_as_errors', function () {
    $student = \App\Models\Student::create(['student_number' => '1202280001', 'name' => 'Partial', 'academic_year' => 2022, 'study_program' => 'Informatika', 'status' => 'Aktif']);
    $this->post(route('sync.import-academic-profile'), ['json_file' => UploadedFile::fake()->createWithContent('partial.json', json_encode(['data' => [['nim' => $student->student_number, 'nama' => 'Partial', 'total_tak' => 0]]]))])
        ->assertSessionHasNoErrors()->assertRedirect(route('sync.index'));
    $log = SyncLog::latest('id')->firstOrFail();
    expect($log->error_message)->toBeNull();
    expect($log->issue_details)->toBe([]);
});


test('sync88_historical_skips_without_details_offer_an_honest_fallback_note', function () {
    $log = SyncLog::create(['module' => 'student', 'status' => 'completed', 'skipped_records' => 3]);
    $this->get(route('sync.index'))->assertOk()->assertSee('Lihat catatan');
    $this->getJson(route('sync.logs.details', $log))->assertOk()
        ->assertJsonPath('issues.0.message', '3 data dilewati; rincian belum tersedia untuk log ini.')
        ->assertJsonPath('issues.0.line', null);
});

test('sync88_successful_partial_import_still_reports_a_failed_source_menu_without_raw_tokens', function () {
    $student = \App\Models\Student::create(['student_number' => '1202280001', 'name' => 'Partial', 'academic_year' => 2022, 'study_program' => 'Informatika', 'status' => 'Aktif']);
    $row = ['nim' => $student->student_number, 'nama' => 'Partial', 'total_tak' => 0, 'error' => 'bahasa: private-token'];
    $this->post(route('sync.import-academic-profile'), ['json_file' => UploadedFile::fake()->createWithContent('partial.json', json_encode(['data' => [$row]]))])
        ->assertSessionHasNoErrors()->assertRedirect(route('sync.index'));
    $log = SyncLog::latest('id')->firstOrFail();
    expect($log->issue_details)->toHaveCount(1);
    expect($log->issue_details[0])->toMatchArray(['nim' => $student->student_number, 'record' => 1, 'message' => 'Pengambilan data menu bahasa gagal.']);
    expect($log->error_message)->not->toContain('private-token');
});

test('sync_index_and_status_avoid_sorting_large_text_or_json_columns_and_preserve_order', function () {
    $largePayload = str_repeat('Catatan error panjang ', 1500);
    $largeIssues = array_map(
        fn ($i) => ['nim' => '120229'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'name' => 'Mhs '.$i, 'record' => $i, 'path' => "$.data[{$i}]", 'line' => $i + 1, 'message' => $largePayload],
        range(1, 5)
    );

    $expectedStudentIds = [];
    foreach (range(1, 25) as $i) {
        $module = $i <= 15 ? 'student' : 'course';
        $timestamp = now()->subMinutes(30 - $i);
        $log = SyncLog::forceCreate([
            'module' => $module,
            'status' => $i === 25 ? 'failed' : 'completed',
            'total_records' => 10,
            'processed_records' => $i === 25 ? 0 : 9,
            'skipped_records' => $i === 25 ? 10 : 1,
            'error_message' => $largePayload,
            'issue_details' => $largeIssues,
            'triggered_by' => 'sync-test@example.test',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        if ($module === 'student') {
            $expectedStudentIds[] = $log->id;
        }
    }

    // Reverse to match descending created_at order and keep latest 10
    $expectedTop10StudentIds = array_slice(array_reverse($expectedStudentIds), 0, 10);

    foreach (range(1, 12) as $j) {
        $timestamp = now()->subMinutes(20 - $j);
        DB::table('room_import_logs')->insert([
            'user_id' => $this->sync88User->id,
            'filename' => "room-{$j}.json",
            'rows_imported' => 5,
            'errors' => json_encode([['row' => $j, 'message' => $largePayload]]),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    $executedSql = [];
    DB::listen(function ($query) use (&$executedSql) {
        $executedSql[] = strtolower($query->sql);
    });

    $this->get(route('sync.index'))
        ->assertOk()
        ->assertSee('Lihat catatan');

    $statusResponse = $this->getJson(route('sync.status', ['module' => 'student']))
        ->assertOk()
        ->assertJsonCount(10);

    expect(array_column($statusResponse->json(), 'id'))->toBe($expectedTop10StudentIds);

    $logTableQueries = array_filter(
        $executedSql,
        fn ($sql) => str_contains($sql, 'sync_logs') || str_contains($sql, 'room_import_logs')
    );

    expect($logTableQueries)->not->toBeEmpty();

    foreach ($logTableQueries as $sql) {
        if (str_contains($sql, 'order by')) {
            expect($sql)->not->toContain('error_message');
            expect($sql)->not->toContain('issue_details');
            expect($sql)->not->toContain('errors');
            expect($sql)->toMatch('/^select\s+["`]?id["`]?\s+from\s+/');
        }
    }
});

test('sync details expose a success count and categorize historical failures and skips for NIM filtering', function () {
    $log = SyncLog::create(['module' => 'academic_profile', 'status' => 'completed', 'processed_records' => 4,
        'issue_details' => [
            ['nim' => '1202280010', 'message' => 'Pengambilan data menu bahasa gagal.'],
            ['nim' => '1202280002', 'message' => 'Mahasiswa belum terdaftar, dilewati.'],
        ],
    ]);

    $this->get(route('sync.index'))->assertOk()->assertSee('Cari NIM')->assertSee('Semua kategori');
    $this->getJson(route('sync.logs.details', $log))->assertOk()->assertJsonPath('processed', 4)
        ->assertJsonPath('issues.0.nim', '1202280010')->assertJsonPath('issues.0.category', 'failed')
        ->assertJsonPath('issues.1.nim', '1202280002')->assertJsonPath('issues.1.category', 'skipped');
});

test('room synchronization notes use the same permission and category format', function () {
    $id = \Illuminate\Support\Facades\DB::table('room_import_logs')->insertGetId([
        'user_id' => $this->sync88User->id, 'filename' => 'jadwal.json', 'rows_imported' => 0,
        'errors' => json_encode([
            'Periode sumber belum terdaftar.',
            ['row' => 7, 'message' => 'Kode ruang tidak diketahui.'],
        ]), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $url = route('sync.room-logs.details', $id);
    $this->get(route('sync.index'))->assertOk()->assertSee($url);
    $this->getJson($url)->assertOk()->assertJsonPath('processed', 0)
        ->assertJsonPath('issues.0.category', 'failed')
        ->assertJsonPath('issues.1.record', 7)->assertJsonPath('issues.1.message', 'Kode ruang tidak diketahui.');
    $this->sync88User->revokePermissionTo('sync_read');
    $this->getJson($url)->assertForbidden();
});
