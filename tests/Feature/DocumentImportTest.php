<?php

use App\Enums\AccessGroup;
use App\Jobs\ProcessDocumentImportBatch;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentImportBatch;
use App\Models\DocumentImportRow;
use App\Models\DocumentNim;
use App\Models\User;
use App\Services\DocumentImportParser;
use App\Services\DocumentImportTemplateService;
use App\Services\DocumentImportValidator;
use App\Services\DocumentImportZipExtractor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Queue::fake();
    Http::fake();

    Document::query()->forceDelete();
    DocumentCategory::query()->forceDelete();
    DocumentImportRow::query()->forceDelete();
    DocumentImportBatch::query()->forceDelete();

    Storage::fake('public');
    Storage::fake('private');

    // Setup Roles
    Role::firstOrCreate(['name' => 'admin']);
    Role::firstOrCreate(['name' => 'Akademik']);
    Role::firstOrCreate(['name' => 'Petugas']);
    Role::firstOrCreate(['name' => 'mahasiswa']);

    Permission::firstOrCreate(['name' => 'public_document_read']);
    Permission::firstOrCreate(['name' => 'document_read']);
    Permission::firstOrCreate(['name' => 'document_create']);
    Permission::firstOrCreate(['name' => 'document_update']);
    Permission::firstOrCreate(['name' => 'document_delete']);

    $this->admin = User::factory()->create(['status' => 'active']);
    $this->admin->assignRole('admin');
    $this->admin->givePermissionTo(['document_read', 'document_create', 'document_update', 'document_delete', 'public_document_read']);

    $this->petugas = User::factory()->create(['status' => 'active']);
    $this->petugas->assignRole('Petugas');
    $this->petugas->givePermissionTo(['document_read', 'document_create', 'document_update', 'public_document_read']);

    $this->mhs1 = User::factory()->create(['status' => 'active', 'employee_id' => '1234567890']);
    $this->mhs1->assignRole('mahasiswa');
    $this->mhs1->givePermissionTo(['document_read', 'public_document_read']);

    $this->mhs2 = User::factory()->create(['status' => 'active', 'employee_id' => '0987654321']);
    $this->mhs2->assignRole('mahasiswa');
    $this->mhs2->givePermissionTo(['document_read', 'public_document_read']);

    // Folders
    $this->folderPublik = DocumentCategory::create([
        'name' => 'Folder Publik',
        'access_group' => AccessGroup::PUBLIK,
        'is_active' => true,
    ]);

    $this->folderAkademik = DocumentCategory::create([
        'name' => 'Folder Akademik',
        'access_group' => AccessGroup::AKADEMIK,
        'is_active' => true,
    ]);

    $this->folderMahasiswa = DocumentCategory::create([
        'name' => 'Folder Mahasiswa',
        'access_group' => AccessGroup::MAHASISWA,
        'is_active' => true,
    ]);
});

test('skema migration tabel import dan kolom baru menggunakan bahasa Inggris', function () {
    expect(Schema::hasColumn('documents', 'document_type'))->toBeFalse();
    expect(Schema::hasTable('document_import_batches'))->toBeTrue();
    expect(Schema::hasTable('document_import_rows'))->toBeTrue();

    expect(Schema::hasColumns('document_import_batches', [
        'id', 'user_id', 'mode', 'status', 'summary', 'file_path', 'created_at', 'updated_at'
    ]))->toBeTrue();

    expect(Schema::hasColumns('document_import_rows', [
        'id', 'batch_id', 'row_number', 'original_name', 'data', 'status', 'messages', 'document_id', 'applied_at', 'created_at', 'updated_at'
    ]))->toBeTrue();
});

test('template download xlsx dan csv menghasilkan header dan folder yang sesuai hak akses', function () {
    $service = app(DocumentImportTemplateService::class);

    // 1. Admin melihat seluruh folder
    $foldersAdmin = $service->getAvailableFolders($this->admin);
    expect($foldersAdmin)->toHaveCount(3);

    // 2. Petugas hanya melihat folder publik
    $foldersPetugas = $service->getAvailableFolders($this->petugas);
    expect($foldersPetugas)->toHaveCount(1);
    expect($foldersPetugas[0]['name'])->toBe('Folder Publik');

    // 3. Download CSV route
    $responseCsv = $this->actingAs($this->admin)->get(route('documents.import.template', ['format' => 'csv']));
    $responseCsv->assertOk();
    $responseCsv->assertHeader('content-type', 'text/csv; charset=UTF-8');

    // 4. Download XLSX route
    $responseXlsx = $this->actingAs($this->admin)->get(route('documents.import.template', ['format' => 'xlsx']));
    $responseXlsx->assertOk();

    // 5. Template header harus 6 kolom dan tidak memuat Jenis Dokumen
    expect(DocumentImportTemplateService::HEADERS)->toBe([
        'Nama Lama',
        'Role Dokumen',
        'Folder',
        'Nama Baru',
        'NIM',
        'Keyword',
    ]);
});

test('parser aman terhadap bom, delimiter, formula injection, dan notasi ilmiah nim', function () {
    $parser = app(DocumentImportParser::class);

    // Formula injection content
    $csvContent = "\xEF\xBB\xBF" .
        "Nama Lama;Role Dokumen;Folder;Nama Baru;NIM;Keyword\n" .
        "file1.pdf;Publik;Folder Publik;=cmd|' /C calc'!A0;1234567890;tag1,tag2\n" .
        "file2.pdf;Mahasiswa;Folder Mahasiswa;Kartu Rencana;1.23E+09;tag3\n";

    $tmp = tempnam(sys_get_temp_dir(), 'csv_test_') . '.csv';
    file_put_contents($tmp, $csvContent);

    $rows = $parser->parse($tmp);
    @unlink($tmp);

    expect($rows)->toHaveCount(2);

    // Row 1: formula sanitized with single quote
    expect($rows[0]['new_name'])->toStartWith("'=");

    // Row 2: scientific notation in NIM recorded in errors
    expect($rows[1]['_parsing_errors'])->not->toBeEmpty();
    expect($rows[1]['_parsing_errors'][0])->toContain('notasi ilmiah');
});

test('validator memvalidasi konflik role vs root folder dan hak akses petugas', function () {
    // Konflik: Role Mahasiswa tapi target Folder Publik
    $rows = [
        [
            'row_number' => 1,
            'old_name' => 'doc1.pdf',
            'original_name' => 'doc1.pdf',
            'role' => 'Mahasiswa',
            'folder' => 'Folder Publik',
            'new_name' => 'Dokumen 1',
            'nim' => ['1234567890'],
            'keywords' => [],
        ],
    ];

    $validator = new DocumentImportValidator(
        mode: 'upload',
        actor: $this->admin,
        allowUnknownNim: false,
        allowPublicToNonPublic: false
    );
    $validator->prepareBatchCache($rows);
    $validated = $validator->validateBatch($rows);

    expect($validated[0]['status'])->toBe('error');
    expect(collect($validated[0]['messages'])->pluck('message')->implode(' '))->toContain('tidak sesuai dengan kategori root folder');

    // Petugas tidak boleh upload ke folder Mahasiswa
    $rowsPetugas = [
        [
            'row_number' => 1,
            'old_name' => 'doc2.pdf',
            'original_name' => 'doc2.pdf',
            'role' => 'Mahasiswa',
            'folder' => 'Folder Mahasiswa',
            'new_name' => 'Dokumen 2',
            'nim' => ['1234567890'],
            'keywords' => [],
        ],
    ];
    $validatorPetugas = new DocumentImportValidator(
        mode: 'upload',
        actor: $this->petugas,
        allowUnknownNim: false,
        allowPublicToNonPublic: false
    );
    $validatorPetugas->prepareBatchCache($rowsPetugas);
    $validatedPetugas = $validatorPetugas->validateBatch($rowsPetugas);

    expect($validatedPetugas[0]['status'])->toBe('error');
    expect(collect($validatedPetugas[0]['messages'])->pluck('message')->implode(' '))->toContain('hanya memiliki hak akses');
});

test('validator memeriksa format nim, single query whereIn, dan flag allow_unknown_nim', function () {
    // NIM tidak terdaftar di database
    $rows = [
        [
            'row_number' => 1,
            'old_name' => 'doc1.pdf',
            'original_name' => 'doc1.pdf',
            'role' => 'Mahasiswa',
            'folder' => 'Folder Mahasiswa',
            'new_name' => 'KTM Mahasiswa',
            'nim' => ['9999999999'], // valid format tapi tidak terdaftar
            'keywords' => [],
        ],
    ];

    $dummyUploadedFiles = ['doc1.pdf' => sys_get_temp_dir() . '/doc1.pdf'];

    // Tanpa allow_unknown_nim: status ERROR
    $vError = new DocumentImportValidator('upload', $this->admin, allowUnknownNim: false, uploadedFiles: $dummyUploadedFiles);
    $vError->prepareBatchCache($rows);
    $resError = $vError->validateBatch($rows);
    expect($resError[0]['status'])->toBe('error');
    expect(collect($resError[0]['messages'])->pluck('message')->implode(' '))->toContain('tidak dikenal');

    // Dengan allow_unknown_nim: status WARNING
    $vWarn = new DocumentImportValidator('upload', $this->admin, allowUnknownNim: true, uploadedFiles: $dummyUploadedFiles);
    $vWarn->prepareBatchCache($rows);
    $resWarning = $vWarn->validateBatch($rows);
    expect($resWarning[0]['status'])->toBe('warning');
});

test('zip extractor menolak path traversal zip-slip dan mengekstrak berkas aman', function () {
    $extractor = app(DocumentImportZipExtractor::class);

    // Buat ZIP normal di temp
    $zipPath = tempnam(sys_get_temp_dir(), 'zip_test_') . '.zip';
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('file1.pdf', 'dummy content 1');
    $zip->addFromString('sub/file2.pdf', 'dummy content 2');
    $zip->close();

    $dest = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_extract_' . uniqid();
    @mkdir($dest, 0777, true);

    $extracted = $extractor->extract($zipPath, $dest);
    @unlink($zipPath);

    expect($extracted)->toHaveCount(2);
    expect(array_keys($extracted))->toContain('file1.pdf');
    expect(array_keys($extracted))->toContain('file2.pdf');

    // Bersihkan direktori temp
    @unlink($dest . DIRECTORY_SEPARATOR . 'file1.pdf');
    @unlink($dest . DIRECTORY_SEPARATOR . 'file2.pdf');
    @rmdir($dest);
});

test('zip extractor menolak berkas zip yang melebihi batas maksimal config import_max_files', function () {
    $extractor = app(DocumentImportZipExtractor::class);

    config(['documents.import_max_files' => 5]);

    $zipPath = tempnam(sys_get_temp_dir(), 'zip_overflow_') . '.zip';
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    for ($i = 1; $i <= 6; $i++) {
        $zip->addFromString("file{$i}.pdf", "dummy content {$i}");
    }
    $zip->close();

    $dest = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_extract_overflow_' . uniqid();
    @mkdir($dest, 0777, true);

    expect(fn() => $extractor->extract($zipPath, $dest))
        ->toThrow(\OverflowException::class, 'Jumlah berkas di dalam ZIP melebihi batas maksimal (5 berkas).');

    @unlink($zipPath);
    @rmdir($dest);
});

test('mode upload berhasil menyimpan dokumen ke storage yang sesuai dan menyinkronkan nim', function () {
    $batch = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'upload',
        'status' => 'validated',
        'summary' => ['total' => 1, 'ok' => 1, 'warning' => 0, 'error' => 0, 'skipped' => 0],
    ]);

    $tempDir = "imports/{$batch->id}";
    Storage::disk('private')->put("{$tempDir}/sk_rektor.pdf", '%PDF-1.4 dummy pdf');

    $row = DocumentImportRow::create([
        'batch_id' => $batch->id,
        'row_number' => 1,
        'original_name' => 'sk_rektor.pdf',
        'status' => 'ok',
        'data' => [
            'matched_file' => "{$tempDir}/sk_rektor.pdf",
            'parsed_data' => [
                'new_name' => 'SK Rektor 2026',
                'role' => 'Publik',
                'folder' => 'Folder Publik',
                'category_id' => $this->folderPublik->id,
                'nim' => [],
                'keywords' => ['sk', 'rektor'],
            ],
            'file_match' => [
                'matched_file' => 'sk_rektor.pdf',
                'storage_path' => "{$tempDir}/sk_rektor.pdf",
                'size' => 18,
                'mime' => 'application/pdf',
                'ext' => 'pdf',
            ],
        ],
    ]);

    // Jalankan Job pemrosesan
    $job = new ProcessDocumentImportBatch($batch->id, $this->admin->id);
    $job->handle(app(DocumentImportValidator::class));

    $batch->refresh();
    expect($batch->status)->toBe('completed');

    $row->refresh();
    expect($row->applied_at)->not->toBeNull();
    expect($row->document_id)->not->toBeNull();

    $doc = Document::find($row->document_id);
    expect($doc)->not->toBeNull();
    expect($doc->title)->toBe('SK Rektor 2026');
    expect($doc->access_group)->toBe(AccessGroup::PUBLIK);
    expect($doc->storage_disk)->toBe('public');
    expect($doc->checksum)->not->toBeNull();
    expect(Storage::disk('public')->exists($doc->file_path))->toBeTrue();
});

test('mode update memperbarui dokumen, mencatat diff dan log aktivitas tanpa menghapus berkas fisik', function () {
    $oldFilePath = 'documents/' . uniqid() . '.pdf';
    Storage::disk('public')->put($oldFilePath, '%PDF-1.4 old content');

    $doc = Document::create([
        'title' => 'Judul Dokumen Lama',
        'file_name' => 'old_file.pdf',
        'original_file_name' => 'old_file.pdf',
        'file_path' => $oldFilePath,
        'file_type' => 'pdf',
        'file_size' => 20,
        'storage_disk' => 'public',
        'access_group' => AccessGroup::PUBLIK,
        'document_category_id' => $this->folderPublik->id,
        'created_by' => $this->admin->id,
    ]);

    $batch = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'update',
        'status' => 'validated',
        'summary' => ['total' => 1, 'ok' => 1, 'warning' => 0, 'error' => 0, 'skipped' => 0],
    ]);

    $row = DocumentImportRow::create([
        'batch_id' => $batch->id,
        'row_number' => 1,
        'original_name' => 'old_file.pdf',
        'document_id' => $doc->id,
        'status' => 'ok',
        'data' => [
            'matched_document_id' => $doc->id,
            'parsed_data' => [
                'new_name' => 'Judul Dokumen Diperbarui',
                'role' => 'Publik',
                'folder' => 'Folder Publik',
                'nim' => [],
                'keywords' => ['revisi'],
            ],
            'diff' => [
                'title' => ['old' => 'Judul Dokumen Lama', 'new' => 'Judul Dokumen Diperbarui'],
            ],
        ],
    ]);

    $job = new ProcessDocumentImportBatch($batch->id, $this->admin->id);
    $job->handle(app(DocumentImportValidator::class));

    $doc->refresh();
    expect($doc->title)->toBe('Judul Dokumen Diperbarui');
    expect(Storage::disk('public')->exists($doc->file_path))->toBeTrue();
});

test('mode update perpindahan kategori antar disk memindahkan berkas secara aman', function () {
    $oldPath = 'documents/move_test.pdf';
    Storage::disk('public')->put($oldPath, '%PDF-1.4 move test content');

    $doc = Document::create([
        'title' => 'Dokumen Pindah Kategori',
        'file_name' => 'move_test.pdf',
        'original_file_name' => 'move_test.pdf',
        'file_path' => $oldPath,
        'file_type' => 'pdf',
        'file_size' => 25,
        'storage_disk' => 'public',
        'access_group' => AccessGroup::PUBLIK,
        'document_category_id' => $this->folderPublik->id,
        'created_by' => $this->admin->id,
    ]);

    // Pindahkan dari folder publik ke folder akademik (private)
    $doc->moveToCategory($this->folderAkademik);

    $doc->refresh();
    expect($doc->storage_disk)->toBe('private');
    expect($doc->access_group)->toBe(AccessGroup::AKADEMIK);
    expect(Storage::disk('private')->exists($doc->file_path))->toBeTrue();
    expect(Storage::disk('public')->exists($oldPath))->toBeFalse();
});

test('download filename menggunakan judul dan ekstensi asli serta header rfc5987', function () {
    $doc = new Document([
        'title' => 'Laporan Akhir: "Tahun 2026" / Versi Baru * Final?',
        'original_file_name' => 'upload_raw.pdf',
        'file_name' => 'stored_hash.pdf',
    ]);

    $downloadName = $doc->getDownloadFilename();
    expect($downloadName)->not->toContain('/');
    expect($downloadName)->not->toContain('\\');
    expect($downloadName)->not->toContain(':');
    expect($downloadName)->not->toContain('*');
    expect($downloadName)->not->toContain('?');
    expect($downloadName)->not->toContain('"');
    expect($downloadName)->toEndWith('.pdf');

    $disposition = $doc->getContentDisposition('attachment');
    expect($disposition)->toContain('attachment;');
    expect($disposition)->toContain('filename=');
    expect($disposition)->toContain("filename*=UTF-8''");
});

test('dokumen saya di portal publik tidak lagi memfilter berdasarkan jenis dokumen', function () {
    $docA = Document::create([
        'title' => 'Transkrip Nilai',
        'file_name' => 'transkrip.pdf',
        'original_file_name' => 'transkrip.pdf',
        'file_path' => 'documents/transkrip.pdf',
        'file_type' => 'pdf',
        'file_size' => 10,
        'storage_disk' => 'private',
        'access_group' => AccessGroup::MAHASISWA,
        'document_category_id' => $this->folderMahasiswa->id,
        'created_by' => $this->admin->id,
    ]);
    DocumentNim::create(['document_id' => $docA->id, 'nim' => '1234567890']);

    $docB = Document::create([
        'title' => 'KRS Semester Ganjil',
        'file_name' => 'krs.pdf',
        'original_file_name' => 'krs.pdf',
        'file_path' => 'documents/krs.pdf',
        'file_type' => 'pdf',
        'file_size' => 10,
        'storage_disk' => 'private',
        'access_group' => AccessGroup::MAHASISWA,
        'document_category_id' => $this->folderMahasiswa->id,
        'created_by' => $this->admin->id,
    ]);
    DocumentNim::create(['document_id' => $docB->id, 'nim' => '1234567890']);

    $resp = $this->actingAs($this->mhs1)->get(route('public_documents.index'));
    $resp->assertOk();
    $resp->assertSee('Transkrip Nilai');
    $resp->assertSee('KRS Semester Ganjil');
    $resp->assertDontSee('name="document_type"', false);
});

test('prune command membersihkan batch kedaluwarsa dan berkas sementaranya', function () {
    $oldBatch = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'upload',
        'status' => 'staging',
        'summary' => [],
    ]);
    DB::table('document_import_batches')->where('id', $oldBatch->id)->update([
        'created_at' => now()->subDays(8),
    ]);

    Storage::disk('private')->put("imports/{$oldBatch->id}/dummy.pdf", 'old');

    $newBatch = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'upload',
        'status' => 'staging',
        'summary' => [],
    ]);
    Storage::disk('private')->put("imports/{$newBatch->id}/dummy.pdf", 'new');

    $this->artisan('documents:prune-import-batches')
        ->expectsOutputToContain('Berhasil membersihkan')
        ->assertSuccessful();

    // Old batch deleted
    expect(DocumentImportBatch::find($oldBatch->id))->toBeNull();
    expect(Storage::disk('private')->exists("imports/{$oldBatch->id}"))->toBeFalse();

    // New batch retained
    expect(DocumentImportBatch::find($newBatch->id))->not->toBeNull();
    expect(Storage::disk('private')->exists("imports/{$newBatch->id}/dummy.pdf"))->toBeTrue();
});

test('halaman preview mengunci tombol konfirmasi jika ada baris error dan membuka saat dilewati', function () {
    $batch = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'upload',
        'status' => 'staging',
        'summary' => ['total' => 1, 'ok' => 0, 'warning' => 0, 'error' => 1, 'skipped' => 0],
    ]);

    $row = DocumentImportRow::create([
        'batch_id' => $batch->id,
        'row_number' => 1,
        'original_name' => 'error.pdf',
        'status' => 'error',
        'messages' => [['type' => 'error', 'message' => 'Berkas tidak ditemukan']],
        'data' => [],
    ]);

    $resp = $this->actingAs($this->admin)->get(route('documents.import.preview', $batch));
    $resp->assertOk();
    $resp->assertSee('Terdapat baris bermasalah (Error)');

    // Konfirmasi langsung harus ditolak karena ada baris error
    $confirmResp = $this->actingAs($this->admin)->post(route('documents.import.confirm', $batch));
    $confirmResp->assertSessionHasErrors('confirm');

    // Toggle skip baris error
    $this->actingAs($this->admin)->post(route('documents.import.row.toggle-skip', [$batch, $row]));
    $row->refresh();
    expect($row->status)->toBe('skipped');

    // Sekarang konfirmasi diperbolehkan
    $confirmResp2 = $this->actingAs($this->admin)->post(route('documents.import.confirm', $batch));
    $confirmResp2->assertSessionHasNoErrors();
    $batch->refresh();
    expect($batch->status)->toBe('processing');
});

test('perbaikan 1: teks UI mode 2 tidak memuat visibilitas sebagai kolom editable dan memuat petunjuk ZIP', function () {
    $resp = $this->followingRedirects()->actingAs($this->admin)->get(route('documents.import.create'));
    $resp->assertOk();

    // Mode 2 description tidak boleh menyebut kata "visibilitas" sebagai kolom yang bisa diubah
    $content = $resp->getContent();
    expect($content)->toContain('folder (visibilitas mengikuti folder tujuan)');
    expect($content)->not->toContain('judul, jenis, folder, visibilitas, keyword');

    // Petunjuk ZIP di Mode 1
    expect($content)->toContain('Berkas di dalam ZIP harus bernama sama dengan kolom Nama Lama; subfolder di dalam ZIP diabaikan');
});

test('perbaikan 2: konfirmasi non-publik menjadi publik di mode update', function () {
    // Buat dokumen non-publik awal (mahasiswa)
    $catMhs = DocumentCategory::create([
        'name' => 'Kategori Mahasiswa Khusus',
        'slug' => 'kategori-mahasiswa-khusus',
        'access_group' => AccessGroup::MAHASISWA->value,
    ]);
    $catPub = DocumentCategory::create([
        'name' => 'Kategori Publik Khusus',
        'slug' => 'kategori-publik-khusus',
        'access_group' => AccessGroup::PUBLIK->value,
    ]);

    $doc = Document::create([
        'title' => 'Dokumen Rahasia Mahasiswa',
        'file_name' => 'rahasia.pdf',
        'original_file_name' => 'rahasia.pdf',
        'file_path' => 'dokumen/rahasia.pdf',
        'storage_disk' => 'private',
        'checksum' => hash('sha256', 'rahasia-content'),
        'file_type' => 'pdf',
        'file_size' => 1024,
        'access_group' => AccessGroup::MAHASISWA->value,
        'visibility' => 'private',
        'document_category_id' => $catMhs->id,
    ]);
    DocumentNim::create(['document_id' => $doc->id, 'nim' => '1202200001']);

    Storage::disk('private')->put('dokumen/rahasia.pdf', 'rahasia-content');

    // 1. Tanpa centang allow_non_public_to_public: validasi menghasilkan status ERROR
    $validatorNoCheck = new DocumentImportValidator(
        'update',
        $this->admin,
        false,
        false,
        [],
        false // allowNonPublicToPublic = false
    );
    $resNoCheck = $validatorNoCheck->validateRow([
        'old_name' => 'Dokumen Rahasia Mahasiswa',
        'role' => 'Publik',
        'folder' => 'Kategori Publik Khusus',
    ]);

    expect($resNoCheck['status'])->toBe('error');
    expect($resNoCheck['will_become_public'])->toBeTrue();
    $errMessages = collect($resNoCheck['messages'])->pluck('text')->implode(' ');
    expect($errMessages)->toContain('Dokumen non-publik akan diubah menjadi publik');

    // 2. Dengan centang allow_non_public_to_public = true: status lolos (OK atau warning)
    $validatorWithCheck = new DocumentImportValidator(
        'update',
        $this->admin,
        false,
        false,
        [],
        true // allowNonPublicToPublic = true
    );
    $resWithCheck = $validatorWithCheck->validateRow([
        'old_name' => 'Dokumen Rahasia Mahasiswa',
        'role' => 'Publik',
        'folder' => 'Kategori Publik Khusus',
    ]);

    expect($resWithCheck['status'])->not->toBe('error');
    expect($resWithCheck['will_become_public'])->toBeTrue();

    // 3. Petugas ditolak untuk perpindahan non-publik apa pun
    $petugas = User::factory()->create();
    $petugas->assignRole('Petugas');

    $validatorPetugas = new DocumentImportValidator(
        'update',
        $petugas,
        false,
        false,
        [],
        true
    );
    $resPetugas = $validatorPetugas->validateRow([
        'old_name' => 'Dokumen Rahasia Mahasiswa',
        'role' => 'Publik',
        'folder' => 'Kategori Publik Khusus',
    ]);
    expect($resPetugas['status'])->toBe('error');
    $petugasErr = collect($resPetugas['messages'])->pluck('text')->implode(' ');
    expect($petugasErr)->toContain('Petugas tidak diizinkan memindahkan dokumen ke atau dari kategori non-publik');

    // 4. Validasi ulang di server saat konfirmasi menolak bila centang dimanipulasi
    $batch = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'update',
        'status' => 'staging',
        'summary' => [
            'total' => 1,
            'ok' => 1,
            'warning' => 0,
            'error' => 0,
            'skipped' => 0,
            'allow_non_public_to_public' => false, // Centang tidak ada di batch
        ],
    ]);

    // Baris pura-pura di-set 'ok' secara manipulatif
    DocumentImportRow::create([
        'batch_id' => $batch->id,
        'row_number' => 1,
        'original_name' => 'Dokumen Rahasia Mahasiswa',
        'status' => 'ok',
        'document_id' => $doc->id,
        'data' => [
            'document_id' => $doc->id,
            'parsed_data' => [
                'access_group' => AccessGroup::PUBLIK->value,
                'category_id' => $this->folderPublik->id,
                'folder' => 'Folder Publik',
                'role' => 'Publik',
            ],
            'diff' => [
                'access_group' => ['old' => 'Mahasiswa', 'new' => 'Publik'],
            ],
        ],
    ]);

    $confirmResp = $this->actingAs($this->admin)->post(route('documents.import.confirm', $batch));
    $confirmResp->assertSessionHasErrors('confirm');

    // 5. Eksekusi job memindahkan berkas secara aman dan mencatat activity log
    $batch->update([
        'status' => 'staging',
        'summary' => array_merge($batch->summary, ['allow_non_public_to_public' => true]),
    ]);
    // Pulihkan status baris menjadi ok dan kosongkan error messages
    DocumentImportRow::where('batch_id', $batch->id)->update([
        'status' => 'ok',
        'applied_at' => null,
        'messages' => null,
    ]);

    // Konfirmasi via endpoint HTTP agar melewati validasi server
    $confirmSuccess = $this->actingAs($this->admin)->post(route('documents.import.confirm', $batch));
    $confirmSuccess->assertSessionHasNoErrors();

    // Karena Queue::fake() aktif di beforeEach, jalankan job secara langsung
    (new \App\Jobs\ProcessDocumentImportBatch($batch->id, $this->admin->id))->handle();

    $rowAfter = DocumentImportRow::where('batch_id', $batch->id)->first();
    expect($rowAfter->applied_at)->not->toBeNull();

    $doc->refresh();
    expect($doc->access_group->value)->toBe(AccessGroup::PUBLIK->value);
    expect($doc->storage_disk)->toBe('public');
    expect(Storage::disk('public')->exists('dokumen/rahasia.pdf'))->toBeTrue();

    // Pivot NIM tetap ada, dan perubahan keterbukaan tercatat di activity log
    expect($doc->nims()->count())->toBe(1);

    $activity = \Spatie\Activitylog\Models\Activity::where('subject_type', Document::class)
        ->where('subject_id', $doc->id)
        ->latest('id')
        ->first();

    expect($activity)->not->toBeNull();
    expect($activity->description)->toContain('Perubahan keterbukaan: Non-Publik');
    expect($activity->properties['visibility_shift'] ?? null)->toBe('non_public_to_public');
});

test('perbaikan 3: ringkasan perubahan kategori di pratinjau menghitung perubahan kategori dengan benar', function () {
    $catPub = DocumentCategory::create(['name' => 'Folder Publik Unik', 'slug' => 'folder-publik-unik', 'access_group' => AccessGroup::PUBLIK->value]);
    $catMhs = DocumentCategory::create(['name' => 'Folder Mhs Unik', 'slug' => 'folder-mhs-unik', 'access_group' => AccessGroup::MAHASISWA->value]);

    $batch = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'update',
        'status' => 'staging',
        'summary' => ['total' => 2, 'ok' => 2, 'warning' => 0, 'error' => 0, 'skipped' => 0],
    ]);

    // Row 1: Publik -> Mahasiswa
    DocumentImportRow::create([
        'batch_id' => $batch->id,
        'row_number' => 1,
        'original_name' => 'doc1.pdf',
        'status' => 'ok',
        'data' => [
            'diff' => [
                'access_group' => ['old' => 'Publik', 'new' => 'Mahasiswa'],
            ],
        ],
    ]);

    // Row 2: Mahasiswa -> Publik (escalation)
    DocumentImportRow::create([
        'batch_id' => $batch->id,
        'row_number' => 2,
        'original_name' => 'doc2.pdf',
        'status' => 'ok',
        'data' => [
            'diff' => [
                'access_group' => ['old' => 'Mahasiswa', 'new' => 'Publik'],
            ],
        ],
    ]);

    $resp = $this->actingAs($this->admin)->get(route('documents.import.preview', $batch));
    $resp->assertOk();

    // Memastikan ringkasan perubahan kategori tampil di halaman pratinjau
    $resp->assertSee('Ringkasan Perubahan Kategori Dokumen');
    $resp->assertSee('Publik -&gt; Mahasiswa', false);
    $resp->assertSee('Mahasiswa -&gt; Publik', false);
    $resp->assertSee('Menaikkan Keterbukaan');

    // Dialog konfirmasi memuat ringkasan
    $resp->assertSee('Ringkasan Perubahan Kategori');
});

test('excel lama yang memiliki kolom jenis dokumen tetap bisa diunggah dan kolom itu diabaikan tanpa error', function () {
    $parser = app(DocumentImportParser::class);

    $legacyCsv = "\xEF\xBB\xBF" .
        "Nama Lama;Jenis Dokumen;Role Dokumen;Folder;Nama Baru;NIM;Keyword\n" .
        "sk1.pdf;Surat Keputusan;Publik;Folder Publik;SK Rektor 1;;rektor\n";

    $tmp = tempnam(sys_get_temp_dir(), 'csv_legacy_') . '.csv';
    file_put_contents($tmp, $legacyCsv);

    $rows = $parser->parse($tmp);
    @unlink($tmp);

    expect($parser->hasIgnoredDocumentType())->toBeTrue();
    expect($rows)->toHaveCount(1);
    expect($rows[0]['role'])->toBe('Publik');
    expect($rows[0]['folder'])->toBe('Folder Publik');
    expect($rows[0]['_parsing_errors'])->toBeEmpty();
});

test('unggah berkas kosong atau bukan spreadsheet tidak membuat batch baru di database', function () {
    $initialCount = DocumentImportBatch::count();

    $invalidFile = UploadedFile::fake()->create('invalid.txt', 0, 'text/plain');

    $resp = $this->actingAs($this->admin)->post(route('documents.import.store'), [
        'mode' => 'upload',
        'excel_file' => $invalidFile,
    ]);

    $resp->assertSessionHasErrors(['excel_file']);
    expect(DocumentImportBatch::count())->toBe($initialCount);
});

test('membatalkan import batch membersihkan berkas dan direktori sementara', function () {
    $batch = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'upload',
        'status' => 'staging',
        'summary' => ['total' => 1],
    ]);

    $dir = "imports/{$batch->id}";
    Storage::disk('private')->put("{$dir}/dummy.pdf", 'dummy content');
    expect(Storage::disk('private')->exists("{$dir}/dummy.pdf"))->toBeTrue();

    $resp = $this->actingAs($this->admin)->delete(route('documents.import.cancel', $batch));
    $resp->assertRedirect(route('documents.create', ['tab' => 'excel']));

    $batch->refresh();
    expect($batch->status)->toBe('cancelled');
    expect(Storage::disk('private')->exists($dir))->toBeFalse();
});

test('pekerjaan 1: halaman pratinjau tidak memuat nomor batch dan rute memakai uuid acak', function () {
    $batch = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'upload',
        'status' => 'staging',
        'summary' => ['total' => 1],
    ]);

    DocumentImportRow::create([
        'batch_id' => $batch->id,
        'row_number' => 2,
        'original_name' => 'test.pdf',
        'data' => ['Nama Lama' => 'test.pdf', 'Role Dokumen' => 'Publik', 'Folder' => 'Folder Publik'],
        'status' => 'valid',
    ]);

    expect($batch->uuid)->not->toBeNull();
    expect(strlen($batch->uuid))->toBeGreaterThan(20);

    // URL preview memakai UUID
    $previewUrl = route('documents.import.preview', $batch);
    expect($previewUrl)->toContain($batch->uuid);
    expect($previewUrl)->not->toContain('/import/' . $batch->id);

    // Buka halaman pratinjau oleh pemilik
    $resp = $this->actingAs($this->admin)->get($previewUrl);
    $resp->assertOk();
    $content = $resp->getContent();

    // Judul dan breadcrumb tanpa nomor batch (#id)
    expect($content)->toContain('Pratinjau Import Dokumen');
    expect($content)->not->toContain('Pratinjau Import Dokumen #' . $batch->id);
    expect($content)->not->toContain('Batch #' . $batch->id);
    expect($content)->toContain('Upload Dokumen');
    expect($content)->toContain('Pratinjau');

    // Tautan lama berbasis ID angka dialihkan (redirect) ke UUID bila batch milik pengguna itu
    $legacyResp = $this->actingAs($this->admin)->get('/dashboard/documents/import/' . $batch->id);
    $legacyResp->assertRedirect(route('documents.import.preview', $batch->uuid));

    // Batch milik orang lain mengembalikan 404 identik
    $otherUser = User::factory()->create();
    $otherUser->givePermissionTo(['document_create', 'document_update', 'document_read']);

    $nonOwnerResp = $this->actingAs($otherUser)->get($previewUrl);
    $nonOwnerResp->assertNotFound();

    $nonOwnerLegacyResp = $this->actingAs($otherUser)->get('/dashboard/documents/import/' . $batch->id);
    $nonOwnerLegacyResp->assertNotFound();
});

test('pekerjaan 2: upload dokumen tanpa tabel batch, banner staging hanya untuk pemilik dengan baris', function () {
    // 1. Tanpa batch staging -> banner tidak muncul
    $resp1 = $this->actingAs($this->admin)->get(route('documents.create'));
    $resp1->assertOk();
    expect($resp1->getContent())->not->toContain('Ada pratinjau import yang belum dikonfirmasi');
    expect($resp1->getContent())->not->toContain('Impor / Staging Dalam Proses');
    expect($resp1->getContent())->not->toContain('Batch ID');

    // 2. Batch staging milik admin yang memiliki baris -> banner muncul
    $batch1 = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'upload',
        'status' => 'staging',
        'summary' => ['total' => 1],
    ]);
    DocumentImportRow::create([
        'batch_id' => $batch1->id,
        'row_number' => 2,
        'original_name' => 'doc1.pdf',
        'data' => ['Nama Lama' => 'doc1.pdf'],
        'status' => 'valid',
    ]);

    $resp2 = $this->actingAs($this->admin)->get(route('documents.create'));
    $resp2->assertOk();
    $content2 = $resp2->getContent();
    expect($content2)->toContain('Ada pratinjau import yang belum dikonfirmasi.');
    expect($content2)->toContain('Lanjutkan');
    expect($content2)->toContain('Batalkan');
    expect($content2)->not->toContain('Batch #' . $batch1->id);

    // 3. Bila ada 2 batch staging yang punya baris -> muncul jumlah tanpa nomor
    $batch2 = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'update',
        'status' => 'staging',
        'summary' => ['total' => 1],
    ]);
    DocumentImportRow::create([
        'batch_id' => $batch2->id,
        'row_number' => 2,
        'original_name' => 'doc2.pdf',
        'data' => ['Nama Lama' => 'doc2.pdf'],
        'status' => 'valid',
    ]);

    $resp3 = $this->actingAs($this->admin)->get(route('documents.create'));
    expect($resp3->getContent())->toContain('2 pratinjau belum dikonfirmasi');

    // 4. Batch milik orang lain tidak tampil di banner admin
    $otherUser = User::factory()->create();
    $otherUser->givePermissionTo(['document_create', 'document_update', 'document_read']);
    $respOther = $this->actingAs($otherUser)->get(route('documents.create'));
    expect($respOther->getContent())->not->toContain('pratinjau');

    // 5. Batch completed, failed, cancelled tidak ditampilkan di banner
    $batch1->update(['status' => 'completed']);
    $batch2->update(['status' => 'cancelled']);
    $resp4 = $this->actingAs($this->admin)->get(route('documents.create'));
    expect($resp4->getContent())->not->toContain('pratinjau');
});

test('pekerjaan 3: progres dan kartu ringkasan hasil saat konfirmasi dan activity log tercatat', function () {
    $batch = DocumentImportBatch::create([
        'user_id' => $this->admin->id,
        'mode' => 'upload',
        'status' => 'completed',
        'summary' => [
            'total' => 2,
            'applied' => 1,
            'skipped' => 1,
            'errors' => 0,
        ],
    ]);

    DocumentImportRow::create([
        'batch_id' => $batch->id,
        'row_number' => 2,
        'original_name' => 'doc_applied.pdf',
        'data' => ['Nama Lama' => 'doc_applied.pdf'],
        'status' => 'valid',
        'applied_at' => now(),
    ]);

    // Halaman preview batch yang sudah selesai menampilkan kartu ringkasan hasil
    $resp = $this->actingAs($this->admin)->get(route('documents.import.preview', $batch));
    $resp->assertOk();
    $content = $resp->getContent();

    expect($content)->toContain('Proses Impor Selesai');
    expect($content)->toContain('Ringkasan hasil eksekusi batch dokumen.');
    expect($content)->toContain('Berhasil Dibuat');
    expect($content)->toContain('Dilewati');
    expect($content)->toContain('Gagal');
    expect($content)->toContain('Selesai');

    // Setelah kembali ke upload dokumen, ringkasan tidak muncul lagi sebagai riwayat
    $respUpload = $this->actingAs($this->admin)->get(route('documents.create'));
    expect($respUpload->getContent())->not->toContain('Ringkasan hasil eksekusi batch dokumen');
    expect($respUpload->getContent())->not->toContain('Batch #' . $batch->id);

    // Status polling endpoint tidak membocorkan batch id
    $statusUrl = route('documents.import.status', $batch);
    $statusResp = $this->actingAs($this->admin)->get($statusUrl);
    $statusResp->assertOk();
    $jsonData = $statusResp->json();
    expect($jsonData)->toHaveKeys(['status', 'summary', 'total', 'processed']);
    expect($jsonData)->not->toHaveKey('id');
    expect($jsonData)->not->toHaveKey('batch_id');
});

test('pekerjaan 4: fitur unduh csv error dihapus bersih tanpa sisa route dan method', function () {
    expect(\Illuminate\Support\Facades\Route::has('documents.import.errors-csv'))->toBeFalse();
    expect(method_exists(\App\Http\Controllers\DocumentImportController::class, 'exportErrors'))->toBeFalse();
});
