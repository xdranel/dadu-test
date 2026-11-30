<?php

use App\Enums\AccessGroup;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentImportBatch;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');

    $this->petugas = User::factory()->create();
    $this->petugas->assignRole('Petugas');
    $this->petugas->givePermissionTo(['document_create', 'document_category_create']);

    Storage::fake('public');
    Storage::fake('private');
});

test('folder root memiliki 4 pilihan visibilitas dan Petugas hanya boleh membuat folder publik', function () {
    // Admin dapat membuat root folder dengan kategori akademik / non-publik
    $resp = $this->actingAs($this->admin)->post(route('document_categories.store'), [
        'name'         => 'Folder Akademik Root',
        'access_group' => AccessGroup::AKADEMIK->value,
    ]);
    $resp->assertRedirect();
    expect(DocumentCategory::where('name', 'Folder Akademik Root')->first()->access_group)
        ->toBe(AccessGroup::AKADEMIK);

    // Petugas dilarang membuat folder non-publik
    $respPetugas = $this->actingAs($this->petugas)->post(route('document_categories.store'), [
        'name'         => 'Folder Ilegal Petugas',
        'access_group' => AccessGroup::AKADEMIK->value,
    ]);
    $respPetugas->assertForbidden();

    // Petugas diizinkan membuat folder publik
    $respPetugasOk = $this->actingAs($this->petugas)->post(route('document_categories.store'), [
        'name'         => 'Folder Publik Petugas',
        'access_group' => AccessGroup::PUBLIK->value,
    ]);
    $respPetugasOk->assertRedirect();
    expect(DocumentCategory::where('name', 'Folder Publik Petugas')->exists())->toBeTrue();
});

test('subfolder menolak access_group yang dikirim secara langsung dan mewarisi induk', function () {
    $parent = DocumentCategory::create([
        'name'         => 'Induk Mahasiswa',
        'slug'         => 'induk-mahasiswa',
        'access_group' => AccessGroup::MAHASISWA->value,
    ]);

    // Subfolder mengirim access_group ditolak (prohibited)
    $resp = $this->actingAs($this->admin)->post(route('document_categories.store'), [
        'name'         => 'Subfolder Coba Ubah',
        'parent_id'    => $parent->id,
        'access_group' => AccessGroup::PUBLIK->value,
    ]);
    $resp->assertSessionHasErrors(['access_group']);

    // Subfolder tanpa access_group berhasil dibuat dan mewarisi induk
    $respOk = $this->actingAs($this->admin)->post(route('document_categories.store'), [
        'name'      => 'Subfolder Sah',
        'parent_id' => $parent->id,
    ]);
    $respOk->assertRedirect();

    $sub = DocumentCategory::where('name', 'Subfolder Sah')->first();
    expect($sub)->not->toBeNull();
    expect($sub->access_group)->toBe(AccessGroup::MAHASISWA);
});

test('toggle tampil meski kosong hanya berlaku untuk folder berkategori publik', function () {
    // Root publik dengan show_when_empty = true disimpan
    $resp = $this->actingAs($this->admin)->post(route('document_categories.store'), [
        'name'            => 'Publik Kosong',
        'access_group'    => AccessGroup::PUBLIK->value,
        'show_when_empty' => 1,
    ]);
    $resp->assertRedirect();
    expect(DocumentCategory::where('name', 'Publik Kosong')->value('show_when_empty'))->toBeTrue();

    // Root non-publik dengan show_when_empty = true di-reset menjadi false
    $resp2 = $this->actingAs($this->admin)->post(route('document_categories.store'), [
        'name'            => 'Non Publik Kosong',
        'access_group'    => AccessGroup::DOSEN_STAF->value,
        'show_when_empty' => 1,
    ]);
    $resp2->assertRedirect();
    expect(DocumentCategory::where('name', 'Non Publik Kosong')->value('show_when_empty'))->toBeFalse();
});

test('header folder hanya memuat satu tombol upload dokumen dan rute lama redirect ke tab yang sesuai', function () {
    $resp = $this->actingAs($this->admin)->get(route('documents.index'));
    $resp->assertOk();
    $content = $resp->getContent();

    // Tombol Import Massal di header sudah tidak ada
    expect($content)->not->toContain('title="Import Massal Dokumen (Excel / ZIP)"');
    expect($content)->toContain('Upload Dokumen');

    // Rute lama documents.import.create redirect ke documents.create?tab=excel
    $redirectResp = $this->actingAs($this->admin)->get(route('documents.import.create'));
    $redirectResp->assertRedirect(route('documents.create', ['tab' => 'excel']));

    // documents.import.create?mode=update redirect ke documents.create?tab=update
    $redirectRespUpdate = $this->actingAs($this->admin)->get(route('documents.import.create', ['mode' => 'update']));
    $redirectRespUpdate->assertRedirect(route('documents.create', ['tab' => 'update', 'mode' => 'update']));
});

test('tab tanpa excel: 1 berkas non-mahasiswa langsung tersimpan di disk yang sesuai', function () {
    $cat = DocumentCategory::create([
        'name'         => 'Folder Dosen',
        'slug'         => 'folder-dosen',
        'access_group' => AccessGroup::DOSEN_STAF->value,
    ]);

    $file = UploadedFile::fake()->create('laporan.pdf', 500, 'application/pdf');

    $resp = $this->actingAs($this->admin)->post(route('documents.store'), [
        'document_category_id' => $cat->id,
        'title'                => 'Laporan Tahunan Dosen',
        'files'                => [$file],
    ]);

    $resp->assertRedirect();
    $doc = Document::where('title', 'Laporan Tahunan Dosen')->first();
    expect($doc)->not->toBeNull();
    expect($doc->access_group)->toBe(AccessGroup::DOSEN_STAF);
    expect($doc->storage_disk)->toBe('private');
    expect(Storage::disk('private')->exists($doc->file_path))->toBeTrue();
});

test('tab tanpa excel: folder mahasiswa WAJIB NIM dan dialihkan ke batch staging pratinjau', function () {
    $catMhs = DocumentCategory::create([
        'name'         => 'Folder Khusus Mhs',
        'slug'         => 'folder-khusus-mhs',
        'access_group' => AccessGroup::MAHASISWA->value,
    ]);

    $file = UploadedFile::fake()->create('surat.pdf', 200, 'application/pdf');

    // Tanpa NIM -> ditolak validasi
    $respErr = $this->actingAs($this->admin)->post(route('documents.store'), [
        'document_category_id' => $catMhs->id,
        'title'                => 'Surat Peringatan Mahasiswa',
        'files'                => [$file],
    ]);
    $respErr->assertSessionHasErrors(['nim']);

    // Dengan NIM -> masuk staging batch dan redirect ke preview
    $respOk = $this->actingAs($this->admin)->post(route('documents.store'), [
        'document_category_id' => $catMhs->id,
        'title'                => 'Surat Peringatan Mahasiswa',
        'nim'                  => '0123456789',
        'allow_unknown_nim'    => 1,
        'files'                => [$file],
    ]);

    $batch = DocumentImportBatch::latest()->first();
    expect($batch)->not->toBeNull();
    expect($batch->mode)->toBe('upload');
    expect($batch->summary['source'] ?? '')->toBe('manual');
    $respOk->assertRedirect(route('documents.import.preview', $batch));
});

test('tab tanpa excel: banyak berkas dialihkan ke batch staging pratinjau', function () {
    $catPublik = DocumentCategory::create([
        'name'         => 'Folder Publik Multi',
        'slug'         => 'folder-publik-multi',
        'access_group' => AccessGroup::PUBLIK->value,
    ]);

    $files = [
        UploadedFile::fake()->create('file1.pdf', 100, 'application/pdf'),
        UploadedFile::fake()->create('file2.pdf', 100, 'application/pdf'),
    ];

    $resp = $this->actingAs($this->admin)->post(route('documents.store'), [
        'document_category_id' => $catPublik->id,
        'files'                => $files,
    ]);

    $batch = DocumentImportBatch::latest()->first();
    expect($batch)->not->toBeNull();
    $resp->assertRedirect(route('documents.import.preview', $batch));
    expect($batch->rows()->count())->toBe(2);
});

test('tab tanpa excel: menegakkan batas maksimal berkas manual upload dari config', function () {
    $cat = DocumentCategory::create([
        'name'         => 'Folder Test Max',
        'slug'         => 'folder-test-max',
        'access_group' => AccessGroup::PUBLIK->value,
    ]);

    config(['documents.manual_upload_max_files' => 3]);

    $files = [
        UploadedFile::fake()->create('f1.pdf', 50, 'application/pdf'),
        UploadedFile::fake()->create('f2.pdf', 50, 'application/pdf'),
        UploadedFile::fake()->create('f3.pdf', 50, 'application/pdf'),
        UploadedFile::fake()->create('f4.pdf', 50, 'application/pdf'),
    ];

    $resp = $this->actingAs($this->admin)->post(route('documents.store'), [
        'document_category_id' => $cat->id,
        'files'                => $files,
    ]);

    $resp->assertSessionHasErrors(['files']);
});

test('tab tanpa excel: Petugas ditolak mengunggah ke folder non-publik', function () {
    $catNonPublik = DocumentCategory::create([
        'name'         => 'Folder Rahasia Dosen',
        'slug'         => 'folder-rahasia-dosen',
        'access_group' => AccessGroup::DOSEN_STAF->value,
    ]);

    $file = UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf');

    $resp = $this->actingAs($this->petugas)->post(route('documents.store'), [
        'document_category_id' => $catNonPublik->id,
        'files'                => [$file],
    ]);

    $resp->assertForbidden();
});

test('form edit dokumen tunggal tidak memiliki dropdown visibilitas lama dan NIM tampil hanya untuk kategori mahasiswa', function () {
    $catMhs = DocumentCategory::create([
        'name'         => 'Folder Mhs',
        'slug'         => 'folder-mhs',
        'access_group' => AccessGroup::MAHASISWA->value,
    ]);

    $catPublik = DocumentCategory::create([
        'name'         => 'Folder Pub',
        'slug'         => 'folder-pub',
        'access_group' => AccessGroup::PUBLIK->value,
    ]);

    $docMhs = Document::create([
        'document_category_id' => $catMhs->id,
        'title'                => 'Dokumen Mhs',
        'file_name'            => 'mhs.pdf',
        'original_file_name'   => 'mhs.pdf',
        'file_path'            => 'dokumen/mhs.pdf',
        'storage_disk'         => 'private',
        'checksum'             => 'dummy',
        'file_type'            => 'pdf',
        'file_size'            => 1024,
        'access_group'         => AccessGroup::MAHASISWA->value,
        'visibility'           => 'private',
        'owner_nim'            => '12345678',
    ]);

    $docPublik = Document::create([
        'document_category_id' => $catPublik->id,
        'title'                => 'Dokumen Pub',
        'file_name'            => 'pub.pdf',
        'original_file_name'   => 'pub.pdf',
        'file_path'            => 'dokumen/pub.pdf',
        'storage_disk'         => 'public',
        'checksum'             => 'dummy2',
        'file_type'            => 'pdf',
        'file_size'            => 1024,
        'access_group'         => AccessGroup::PUBLIK->value,
        'visibility'           => 'publik',
    ]);

    // Render form edit docMhs -> memuat input NIM
    $respMhs = $this->actingAs($this->admin)->get(route('documents.edit', $docMhs));
    $respMhs->assertOk();
    $contentMhs = $respMhs->getContent();
    expect($contentMhs)->toContain('name="nims"');
    expect($contentMhs)->toContain('12345678');
    expect($contentMhs)->not->toContain('name="visibility"');

    // Render form edit docPublik -> tidak memuat input NIM
    $respPublik = $this->actingAs($this->admin)->get(route('documents.edit', $docPublik));
    $respPublik->assertOk();
    $contentPublik = $respPublik->getContent();
    expect($contentPublik)->not->toContain('name="nims"');
    expect($contentPublik)->not->toContain('name="visibility"');
});
