<?php

use App\Models\GraduationFormGuide;
use App\Models\User;
use App\Services\GraduationFormGuideService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToCreateDirectory;
use League\Flysystem\UnableToWriteFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    foreach (['Akademik', 'Petugas', 'mahasiswa'] as $name) {
        Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }
    foreach (['graduation_registration_read', 'graduation_registration_review'] as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }
    $this->academic = User::factory()->create(['status' => 'active']);
    $this->academic->assignRole('Akademik');
    foreach (['read', 'create', 'update', 'delete'] as $action) {
        $this->academic->givePermissionTo(Permission::firstOrCreate(['name' => 'graduation_form_guide_'.$action, 'guard_name' => 'web']));
    }
    $this->payload = ['slot' => 'student_data', 'title' => 'Panduan Yudisium', 'description' => '<script>alert(1)</script>',
        'url' => 'https://example.test/guide', 'link_label' => 'Buka panduan', 'sort_order' => 2, 'is_active' => true];
});

test('guide administration rejects a role without the required permissions', function () {
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole('Petugas');
    $guide = GraduationFormGuide::create($this->payload);
    $this->actingAs($user);
    $this->get(route('admin.graduation-form-guides.index'))->assertForbidden();
    $this->get('/dashboard/admin/graduation-form-guides/create')->assertForbidden();
    $this->get('/dashboard/admin/graduation-form-guides/'.$guide->id.'/edit')->assertForbidden();
    $this->post(route('admin.graduation-form-guides.store'), $this->payload)->assertForbidden();
    $this->put(route('admin.graduation-form-guides.update', $guide), $this->payload)->assertForbidden();
    $this->delete(route('admin.graduation-form-guides.destroy', $guide))->assertForbidden();
    $this->get(route('dashboard'))->assertDontSee(route('admin.graduation-form-guides.index'), false);
});

test('graduation guide list opens separate forms and groups positions by the student stages', function () {
    $guide = GraduationFormGuide::create($this->payload);
    $base = '/dashboard/admin/graduation-form-guides';
    $edit = route('admin.graduation-form-guides.edit', $guide);
    expect(Str::isUuid($guide->getRouteKey()))->toBeTrue();
    $this->actingAs($this->academic)->get($base)->assertOk()
        ->assertSeeInOrder(['Tahap / dokumen', 'Panduan', 'Urutan / status', 'Aksi'])
        ->assertSee($base.'/create')->assertSee($edit)
        ->assertDontSee($base.'/'.$guide->id.'/edit');
    $this->get($base.'/create')->assertOk()->assertSee('Tambah Panduan Form Yudisium')
        ->assertSeeInOrder(['label="Tahap 1 - Data Dasar"', 'value="title_confirmation"',
            'label="Tahap 2 - Kelengkapan Dokumen"', 'value="language_waiver"',
            'label="Tahap 3 - Predikat Kelulusan"', 'value="journal_published_article"',
            'label="Tinjau dan Kirim"', 'value="review"'], false);
    $this->get($edit)->assertOk()->assertSee('Ubah Panduan Form Yudisium')->assertSee($guide->title);
    $this->get($base.'/'.$guide->id.'/edit')->assertRedirect($edit);
});

test('guide validation rejects unsafe URLs unknown slots bad uploads and excessive sizes', function () {
    $this->actingAs($this->academic);
    foreach (['javascript:alert(1)', 'data:text/html,test', 'ftp://example.test/test'] as $url) {
        $this->post(route('admin.graduation-form-guides.store'), array_replace($this->payload, ['url' => $url]))->assertSessionHasErrors('url');
    }
    $this->post(route('admin.graduation-form-guides.store'), array_replace($this->payload, ['slot' => 'rogue']))->assertSessionHasErrors('slot');
    $this->post(route('admin.graduation-form-guides.store'), $this->payload + ['file' => UploadedFile::fake()->create('bad.svg', 10, 'image/svg+xml')])->assertSessionHasErrors('file');
    $this->post(route('admin.graduation-form-guides.store'), $this->payload + ['file' => UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf')])->assertSessionHasErrors('file');
    expect(GraduationFormGuide::count())->toBe(0);
});

test('guide files persist privately with replacement and delete cleanup after commit', function () {
    $this->actingAs($this->academic)->post(route('admin.graduation-form-guides.store'), $this->payload + ['file' => UploadedFile::fake()->image('example.png')])->assertRedirect();
    $guide = GraduationFormGuide::firstOrFail();
    $old = $guide->file_path;
    expect($old)->toStartWith('graduation/form-guides/');
    Storage::disk('local')->assertExists($old);
    $guides = app(GraduationFormGuideService::class)->activeForSlots([$guide->slot]);
    $html = view('graduation_registrations.partials.form-guides', ['guides' => $guides, 'slot' => $guide->slot])->render();
    expect($html)->toContain('data-document-preview', route('graduation-form-guides.preview', $guide),
        route('graduation-form-guides.download', $guide));
    $this->get(route('graduation-form-guides.preview', $guide))->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->put(route('admin.graduation-form-guides.update', $guide), $this->payload + ['file' => UploadedFile::fake()->create('new.pdf', 10, 'application/pdf')])->assertRedirect();
    $new = $guide->fresh()->file_path;
    expect($new)->not->toBe($old);
    Storage::disk('local')->assertMissing($old);
    Storage::disk('local')->assertExists($new);
    $this->delete(route('admin.graduation-form-guides.destroy', $guide))->assertRedirect();
    Storage::disk('local')->assertMissing($new);
});

test('guide replacement cleans new files when persistence fails and preserves the previous file', function () {
    $service = app(GraduationFormGuideService::class);
    $guide = $service->save(new GraduationFormGuide, $this->payload, UploadedFile::fake()->image('old.png'));
    $path = $guide->file_path;
    $event = 'eloquent.updating: '.GraduationFormGuide::class;
    Event::listen($event, fn () => throw new RuntimeException('persistence failure'));
    try {
        expect(fn () => $service->save($guide, $this->payload, UploadedFile::fake()->image('new.png')))->toThrow(RuntimeException::class, 'persistence failure');
    } finally {
        Event::forget($event);
    }
    expect($guide->fresh()->file_path)->toBe($path);
    expect(Storage::disk('local')->allFiles('graduation/form-guides'))->toBe([$path]);
});

test('outer rollback removes new guide files and preserves prior files for replacement and deletion', function () {
    $service = app(GraduationFormGuideService::class);
    $guide = $service->save(new GraduationFormGuide, $this->payload, UploadedFile::fake()->image('old.png'));
    $old = $guide->file_path;
    DB::beginTransaction();
    try {
        $updated = $service->save($guide, $this->payload, UploadedFile::fake()->image('new.png'));
        $new = $updated->file_path;
        Storage::disk('local')->assertExists([$old, $new]);
    } finally {
        DB::rollBack();
    }
    expect($guide->fresh()->file_path)->toBe($old);
    Storage::disk('local')->assertExists($old);
    Storage::disk('local')->assertMissing($new);
    DB::beginTransaction();
    try {
        $service->delete($guide->fresh());
        Storage::disk('local')->assertExists($old);
    } finally {
        DB::rollBack();
    }
    expect($guide->fresh())->not->toBeNull();
    Storage::disk('local')->assertExists($old);
});

test('graduation form hides slots without active guidance', function (bool $inactive) {
    if ($inactive) {
        GraduationFormGuide::create(array_replace($this->payload, ['slot' => 'diploma_biodata_statement', 'is_active' => false]));
    }
    $grouped = app(GraduationFormGuideService::class)->activeForSlots(['diploma_biodata_statement']);
    $html = view('graduation_registrations.partials.form-guides', ['guides' => $grouped, 'slot' => 'diploma_biodata_statement'])->render();

    expect(trim($html))->toBe('');
})->with(['missing guide' => false, 'inactive guide' => true]);

test('active guides are grouped by slot and consistently ordered and the partial escapes descriptions', function () {
    $late = GraduationFormGuide::create(array_replace($this->payload, ['sort_order' => 9]));
    $early = GraduationFormGuide::create($this->payload);
    GraduationFormGuide::create(array_replace($this->payload, ['is_active' => false]));
    GraduationFormGuide::create(array_replace($this->payload, ['slot' => 'diploma_biodata_statement']));
    $grouped = app(GraduationFormGuideService::class)->activeForSlots(['student_data']);
    expect($grouped->keys()->all())->toBe(['student_data']);
    expect($grouped['student_data']->pluck('id')->all())->toBe([$early->id, $late->id]);
    $html = view('graduation_registrations.partials.form-guides', ['guides' => $grouped, 'slot' => 'student_data'])->render();
    expect($html)->toContain('&lt;script&gt;', 'https://example.test/guide')->not->toContain('<script>alert(1)</script>', 'Contoh belum diatur.');
});

test('guide media requires registration permission or Akademik and inactive media is hidden from readers', function () {
    $guide = app(GraduationFormGuideService::class)->save(new GraduationFormGuide, $this->payload, UploadedFile::fake()->image('example.png'));
    $this->get(route('graduation-form-guides.preview', $guide))->assertRedirect(route('login'));
    $reader = User::factory()->create(['status' => 'active']);
    $this->actingAs($reader)->get(route('graduation-form-guides.preview', $guide))->assertForbidden();
    foreach (['graduation_registration_read', 'graduation_registration_review'] as $permission) {
        $reader->syncPermissions([$permission]);
        $this->actingAs($reader->fresh())->get(route('graduation-form-guides.preview', $guide))->assertOk();
    }
    $guide->update(['is_active' => false]);
    $this->actingAs($reader->fresh())->get(route('graduation-form-guides.preview', $guide))->assertNotFound();
    $this->actingAs($this->academic)->get(route('graduation-form-guides.preview', $guide))->assertOk();
    Storage::disk('local')->delete($guide->file_path);
    $this->get(route('graduation-form-guides.preview', $guide))->assertNotFound();
});

test('graduation guide delegated role CRUD accepts links images and PDFs', function (string $roleName, string $kind) {
    $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
    foreach (['read', 'create', 'update', 'delete'] as $action) {
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'graduation_form_guide_'.$action, 'guard_name' => 'web']));
    }
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole($role);
    $this->actingAs($user);
    $this->get(route('admin.graduation-form-guides.index'))->assertOk();
    $this->get(route('dashboard'))->assertDontSee(route('admin.graduation-form-guides.index'), false);
    if ($roleName === 'admin') {
        $this->get(route('admin.guide-center'))->assertOk()->assertSee(route('admin.graduation-form-guides.index'), false);
    } else {
        $this->get(route('admin.guide-center'))->assertForbidden();
    }
    $payload = $this->payload;
    if ($kind === 'image') {
        $payload['file'] = UploadedFile::fake()->image('example.png');
    }
    if ($kind === 'pdf') {
        $payload['file'] = UploadedFile::fake()->create('example.pdf', 10, 'application/pdf');
    }
    $this->post(route('admin.graduation-form-guides.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
    $guide = GraduationFormGuide::firstOrFail();
    expect($guide->url)->toBe('https://example.test/guide');
    if ($kind !== 'link') {
        Storage::disk('local')->assertExists($guide->file_path);
        $this->get(route('graduation-form-guides.preview', $guide))->assertOk();
    }
    $this->put(route('admin.graduation-form-guides.update', $guide), array_replace($payload, ['title' => 'Updated by role']))->assertSessionHasNoErrors()->assertRedirect();
    $this->patch(route('admin.graduation-form-guides.update', $guide), array_replace($this->payload, ['title' => 'Patched by role']))->assertSessionHasNoErrors()->assertRedirect();
    expect($guide->fresh()->title)->toBe('Patched by role');
    $this->delete(route('admin.graduation-form-guides.destroy', $guide))->assertRedirect();
    expect(GraduationFormGuide::find($guide->id))->toBeNull();
})->with([['admin', 'link'], ['admin', 'image'], ['admin', 'pdf'], ['Petugas', 'link']]);

test('graduation guide create and update permissions remain independent', function () {
    foreach (['create', 'update'] as $action) {
        Permission::firstOrCreate(['name' => 'graduation_form_guide_'.$action, 'guard_name' => 'web']);
    }
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole('Petugas');
    $user->givePermissionTo('graduation_form_guide_update');
    $guide = GraduationFormGuide::create($this->payload);
    $this->actingAs($user);
    $this->get(route('admin.graduation-form-guides.create'))->assertForbidden();
    $this->get(route('admin.graduation-form-guides.edit', $guide))->assertOk();
    $this->post(route('admin.graduation-form-guides.store'), $this->payload)->assertForbidden();
    $this->put(route('admin.graduation-form-guides.update', $guide), array_replace($this->payload, ['title' => 'Update only']))->assertSessionHasNoErrors()->assertRedirect();
    $user->syncPermissions(['graduation_form_guide_create']);
    $this->actingAs($user->fresh());
    $this->get(route('admin.graduation-form-guides.create'))->assertOk();
    $this->get(route('admin.graduation-form-guides.edit', $guide))->assertForbidden();
    $this->put(route('admin.graduation-form-guides.update', $guide), $this->payload)->assertForbidden();
    $this->patch(route('admin.graduation-form-guides.update', $guide), $this->payload)->assertForbidden();
    $this->delete(route('admin.graduation-form-guides.destroy', $guide))->assertForbidden();
    $this->post(route('admin.graduation-form-guides.store'), $this->payload)->assertSessionHasNoErrors()->assertRedirect();
});

test('graduation guide storage failures return a file error and preserve existing data', function (bool $replacement, string $failure) {
    $guide = null;
    $path = null;
    $disk = Storage::disk('local');
    if ($replacement) {
        $guide = app(GraduationFormGuideService::class)->save(new GraduationFormGuide, $this->payload, UploadedFile::fake()->image('old.png'));
        $path = $guide->file_path;
    }
    $adapter = Mockery::mock(FilesystemAdapter::class);
    $write = $adapter->shouldReceive('putFileAs')->once();
    if ($failure === 'mkdir') {
        $write->andThrow(UnableToCreateDirectory::atLocation('/private/server/path', 'Permission denied'));
    } elseif ($failure === 'write') {
        $write->andThrow(UnableToWriteFile::atLocation('/private/server/path', 'Permission denied'));
    } else {
        $write->andReturn(false);
    }
    Storage::shouldReceive('disk')->with('local')->andReturn($adapter);
    $payload = array_replace($this->payload, ['title' => 'Failed new title', 'file' => UploadedFile::fake()->image('new.png')]);
    $this->actingAs($this->academic);
    if ($replacement) {
        $response = $this->putJson(route('admin.graduation-form-guides.update', $guide), $payload);
    } else {
        $response = $this->postJson(route('admin.graduation-form-guides.store'), $payload);
    }
    $response->assertUnprocessable()->assertJsonValidationErrors('file');
    expect($response->getContent())->not->toContain('/private/server/path', 'Permission denied');
    expect(GraduationFormGuide::count())->toBe($replacement ? 1 : 0);
    if ($replacement) {
        expect($guide->fresh()->title)->toBe('Panduan Yudisium');
        expect($guide->fresh()->file_path)->toBe($path);
        $disk->assertExists($path);
        expect($disk->allFiles('graduation/form-guides'))->toBe([$path]);
    }
})->with([[false, 'mkdir'], [true, 'mkdir'], [false, 'write'], [true, 'write'], [false, 'false'], [true, 'false']]);

test('graduation guide downloads are private and deleted guides retain tombstones', function () {
    $guide = app(GraduationFormGuideService::class)->save(new GraduationFormGuide, $this->payload, UploadedFile::fake()->create('guide.pdf', 10, 'application/pdf'));
    $reader = User::factory()->create(['status' => 'active']);
    $this->actingAs($reader)->get(route('graduation-form-guides.download', $guide))->assertForbidden();
    $reader->givePermissionTo('graduation_registration_read');
    $this->actingAs($reader->fresh())->get(route('graduation-form-guides.download', $guide))->assertOk()->assertDownload('guide.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    $guide->update(['is_active' => false]);
    $this->get(route('graduation-form-guides.download', $guide))->assertNotFound();
    $this->actingAs($this->academic)->get(route('graduation-form-guides.preview', $guide))->assertOk();
    $this->delete(route('admin.graduation-form-guides.destroy', $guide))->assertRedirect();
    expect(GraduationFormGuide::withTrashed()->find($guide->id)->trashed())->toBeTrue();
    $this->get(route('graduation-form-guides.preview', $guide))->assertNotFound();
});

test('graduation guide partial never renders historical unsafe links', function () {
    GraduationFormGuide::create(array_replace($this->payload, ['url' => 'javascript:alert(1)']));
    $html = view('graduation_registrations.partials.form-guides', ['formGuides' => app(GraduationFormGuideService::class)->activeForSlots(['student_data']), 'slot' => 'student_data'])->render();
    expect($html)->toContain('Panduan Yudisium')->not->toContain('javascript:');
});
