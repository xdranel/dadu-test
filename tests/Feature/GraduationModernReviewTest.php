<?php

use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDraft;
use App\Models\Student;
use App\Models\User;
use App\Services\GraduationReviewService;
use App\Support\GraduationRequirements;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Storage::fake('local');
    Permission::firstOrCreate(['name' => 'graduation_registration_review', 'guard_name' => 'web']);
    $this->reviewer = User::factory()->create();
    $this->reviewer->givePermissionTo('graduation_registration_review');
    $this->period = GraduationPeriod::create([
        'name' => 'Modern', 'open_at' => now()->subDays(4), 'close_at' => now()->subDays(2),
        'revision_open_at' => now()->subDay(), 'revision_close_at' => now()->addDay(),
        'is_active' => false, 'is_revision_active' => true,
    ]);
    Student::create(['student_number' => '1301200001', 'name' => 'Review Modern',
        'academic_year' => 2022, 'study_program' => 'Informatika', 'email' => 'review-modern@test.local']);
    $this->registration = GraduationRegistration::forceCreate([
        'student_number' => '1301200001', 'student_name' => 'Review Modern', 'study_program' => 'Informatika',
        'graduation_period' => 'Modern', 'graduation_period_id' => $this->period->id,
        'status' => 'submitted', 'requirements_version' => 2, 'lock_version' => 0,
        'honors_predicate' => 'none', 'article_plagiarism_percent' => 12,
        'submitted_payload' => ['honors_predicate' => 'none', 'diploma_biodata_accurate' => true, 'article_plagiarism_percent' => 12],
        'academic_snapshot' => ['eprt' => ['mode' => 'automatic'], 'checks' => [], 'facts' => [], 'snapshot' => []],
    ]);
    $this->attach = function (string $type, string $status = 'pending', bool $exists = true) {
        $path = 'graduation/review/'.$type.'.pdf';
        if ($exists) {
            Storage::disk('local')->put($path, '%PDF-test');
        }

        return $this->registration->documents()->forceCreate(['document_type' => $type, 'file_name' => $type.'.pdf',
            'file_path' => $path, 'file_size' => 9, 'file_type' => 'pdf', 'storage_disk' => 'local', 'status' => $status]);
    };
});

test('yudisium distinguishes an empty active semester from an empty search', function () {
    $this->actingAs($this->reviewer)->get(route('admin.graduation-registrations.index', ['search' => 'Tidak ditemukan']))
        ->assertOk()->assertSee('Tidak ada pengajuan yang cocok dengan filter.');
    AcademicPeriod::create(['year' => '2026/2027', 'semester' => 2, 'label' => 'Genap 2027',
        'start_date' => '2027-02-01', 'end_date' => '2027-07-31', 'is_active' => true]);
    $this->get(route('admin.graduation-registrations.index'))->assertOk()
        ->assertSee('Belum ada pengajuan Yudisium.')->assertDontSee('Tidak ada pengajuan yang cocok dengan filter.');
});

test('modern document rejection leaves overall status unchanged until explicit decision', function () {
    $document = ($this->attach)('approval_sheet');
    foreach (GraduationRequirements::documentTypes($this->registration->submitted_payload, $this->registration->academic_snapshot) as $type => $label) {
        if ($type !== 'approval_sheet') {
            ($this->attach)($type, 'verified');
        }
    }
    $service = app(GraduationReviewService::class);
    $result = $service->markDocument($this->reviewer, $document, ['version' => 0, 'status' => 'rejected', 'notes' => 'Tanda tangan belum lengkap']);
    expect($result->status)->toBe('submitted')->and($result->lock_version)->toBe(1);
    expect($document->fresh()->status)->toBe('rejected');
    $result = $service->decide($this->reviewer, $result, ['version' => 1, 'status' => 'needs_review', 'review_notes' => 'Perbaiki pengesahan']);
    expect($result->status)->toBe('needs_review')->and($result->lock_version)->toBe(2);
});

test('modern revision waits for each document to be reviewed and locks review until resubmission', function () {
    $this->actingAs($this->reviewer);
    ($this->attach)('approval_sheet', 'rejected');
    ($this->attach)('final_thesis_book_full');
    $url = route('admin.graduation-registrations.review', $this->registration);
    $data = ['version' => 0, 'status' => 'needs_review', 'review_notes' => 'Perbaiki pengesahan.'];
    $this->postJson($url, $data)->assertUnprocessable()
        ->assertJsonValidationErrors('documents.final_thesis_book_full');

    $this->registration->forceFill(['status' => 'needs_review'])->save();
    $this->postJson($url, ['version' => 0, 'status' => 'rejected', 'review_notes' => 'Ditolak'])
        ->assertUnprocessable();
    expect($this->registration->fresh()->status)->toBe('needs_review');
});

test('modern cancellation restores submitted while retaining documents and records the transition', function () {
    $this->registration->forceFill(['status' => 'approved', 'reviewed_by' => $this->reviewer->id,
        'reviewed_at' => now(), 'is_free_of_sanction' => true, 'cumlaude_verified_by_admin' => true])->save();
    $doc = ($this->attach)('approval_sheet', 'verified');
    $this->actingAs($this->reviewer)
        ->get(route('admin.graduation-registrations.show', $this->registration))
        ->assertOk()->assertSee('Batalkan Persetujuan');
    $route = route('admin.graduation-registrations.cancel-approval', $this->registration);
    $this->postJson($route, ['version' => 0])->assertOk()->assertJsonPath('status', 'submitted')->assertJsonPath('version', 1);
    $this->postJson($route, ['version' => 0])->assertConflict();
    $registration = $this->registration->fresh();
    expect($registration->reviewed_by)->toBeNull()
        ->and($registration->reviewed_at)->toBeNull()
        ->and((bool) $registration->is_free_of_sanction)->toBeFalse()
        ->and($doc->fresh()->status)->toBe('verified');
    expect($registration->logs()->where('action', 'approval_cancelled')->firstOrFail()->to_status)->toBe('submitted');
});

test('modern cancellation works after the student deadline and respects other active applications', function () {
    $this->registration->forceFill(['status' => 'approved'])->save();
    $this->period->update(['revision_open_at' => now()->addDay(), 'revision_close_at' => now()->addDays(2)]);
    $route = route('admin.graduation-registrations.cancel-approval', $this->registration);
    $this->registration->replicate()->forceFill(['status' => 'submitted'])->save();
    $this->actingAs($this->reviewer)->postJson($route, ['version' => 0])->assertConflict();
    expect($this->registration->fresh()->status)->toBe('approved');
});

test('modern rejected application reopens outside the student revision window and retains its documents', function () {
    $this->registration->forceFill(['status' => 'rejected', 'review_notes' => 'Catatan awal'])->save();
    $doc = ($this->attach)('approval_sheet', 'rejected');
    $draft = GraduationRegistrationDraft::create([
        'owner_user_id' => $this->reviewer->id, 'student_number' => $this->registration->student_number,
        'graduation_period_id' => $this->period->id, 'source_registration_id' => $this->registration->id,
        'source_version' => 0,
    ]);
    $draft->documents()->create(['source_document_id' => $doc->id, 'document_type' => $doc->document_type,
        'file_name' => $doc->file_name, 'file_path' => $doc->file_path, 'storage_disk' => 'local']);
    $this->period->update(['revision_open_at' => now()->subDays(4), 'revision_close_at' => now()->subDay()]);
    $route = route('admin.graduation-registrations.reopen', $this->registration);
    $this->actingAs($this->reviewer)->postJson($route, ['version' => 0])->assertOk()->assertJsonPath('status', 'submitted');

    expect($this->registration->fresh()->review_notes)->toBe('Catatan awal')
        ->and($this->registration->logs()->where('action', 'reopened')->exists())->toBeTrue()
        ->and($doc->fresh()->status)->toBe('rejected')
        ->and($draft->fresh())->toBeNull();
    Storage::disk('local')->assertExists($doc->file_path);
});

test('modern approval blocks values above 25 and accepts values exactly 25', function () {
    $this->registration->forceFill(['book_plagiarism_percent' => 25.01, 'article_plagiarism_percent' => 26])->save();
    foreach (GraduationRequirements::documentTypes($this->registration->submitted_payload, $this->registration->academic_snapshot) as $type => $label) {
        ($this->attach)($type, 'verified');
    }
    $this->actingAs($this->reviewer);
    $url = route('admin.graduation-registrations.review', $this->registration);
    $data = ['version' => 0, 'status' => 'approved', 'is_free_of_sanction' => true];
    $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors(['book_plagiarism_percent', 'article_plagiarism_percent']);
    $this->registration->forceFill(['book_plagiarism_percent' => 25, 'article_plagiarism_percent' => 25])->save();
    $this->postJson($url, $data)->assertOk()->assertJsonPath('status', 'approved');
});

test('modern article correction preserves submitted value and audits before after actor and reason', function () {
    $result = app(GraduationReviewService::class)->updatePlagiarism($this->reviewer, $this->registration,
        ['version' => 0, 'article_plagiarism_percent' => 99.75, 'reason' => 'Diperiksa manual tanpa daftar pustaka']);
    expect((float) $result->article_plagiarism_percent)->toBe(99.75)
        ->and($result->submitted_payload['article_plagiarism_percent'])->toBe(12)
        ->and($result->lock_version)->toBe(1)->and($result->status)->toBe('submitted');
    $log = $result->logs()->first();
    expect($log->performed_by)->toBe($this->reviewer->id)
        ->and((float) $log->metadata['before'])->toBe(12.0)
        ->and((float) $log->metadata['after'])->toBe(99.75)
        ->and($log->notes)->toBe('Diperiksa manual tanpa daftar pustaka');
});

test('modern article correction validates range and reason', function ($value, $reason) {
    expect(fn () => app(GraduationReviewService::class)->updatePlagiarism($this->reviewer, $this->registration,
        ['version' => 0, 'article_plagiarism_percent' => $value, 'reason' => $reason]))->toThrow(ValidationException::class);
    expect($this->registration->fresh()->lock_version)->toBe(0);
})->with([[-1, 'Manual'], [101, 'Manual'], [25, '   ']]);

test('staff can correct book plagiarism without changing the article or the submitted figures', function () {
    $this->registration->forceFill(['book_plagiarism_percent' => 12.5,
        'submitted_payload' => $this->registration->submitted_payload + ['book_plagiarism_percent' => 12.5]])->save();
    $response = $this->actingAs($this->reviewer)->postJson(
        route('admin.graduation-registrations.plagiarism', $this->registration),
        ['version' => 0, 'book_plagiarism_percent' => 27.25, 'reason' => 'Diperiksa manual']);
    $response->assertOk()->assertJsonPath('book_plagiarism_percent', '27.25');
    $registration = $this->registration->fresh();
    expect((float) $registration->article_plagiarism_percent)->toBe(12.0)
        ->and($registration->submitted_payload['book_plagiarism_percent'])->toBe(12.5)
        ->and($registration->logs()->first()->action)->toBe('book_plagiarism_corrected')
        ->and(app(GraduationReviewService::class)->approvalBlockers($registration))
        ->toHaveKey('book_plagiarism_percent');
});

test('predicate correction validates Scholar data and retains the submitted evidence', function () {
    $this->registration->forceFill(['academic_snapshot' => $this->registration->academic_snapshot
        + ['expanded_requirements' => true, 'current_requirements' => true]])->save();
    $document = ($this->attach)('hki_certificate', 'verified');
    foreach (GraduationRequirements::documentTypes($this->registration->submitted_payload, $this->registration->academic_snapshot) as $type => $label) {
        ($this->attach)($type, 'verified');
    }
    $values = ['version' => 0, 'honors_predicate' => 'cumlaude', 'predicate_criteria' => 'journal',
        'scholar_url' => 'https://example.org/citations', 'journal_name' => 'Jurnal Penelitian',
        'journal_url' => 'https://example.org/journal', 'journal_index' => 's1', 'is_published' => true];
    $url = route('admin.graduation-registrations.predicate', $this->registration);
    $this->actingAs($this->reviewer)->postJson($url, $values)->assertUnprocessable()
        ->assertJsonValidationErrors('scholar_url');

    $values['scholar_url'] = 'https://scholar.google.com/citations?user=DX123';
    $this->postJson($url, $values)->assertOk()->assertJsonPath('version', 1);
    $this->postJson($url, $values)->assertConflict();
    $this->actingAs(User::factory()->create())->postJson($url, array_replace($values, ['version' => 1]))->assertForbidden();

    $registration = $this->registration->fresh();
    expect($registration->honors_predicate)->toBe('cumlaude')
        ->and($registration->predicate_journal_index)->toBe('s1')
        ->and($registration->submitted_payload['scholar_url'])->toBe($values['scholar_url'])
        ->and($registration->logs()->where('action', 'predicate_corrected')->first()->metadata['before']['honors_predicate'])->toBe('none')
        ->and($document->fresh()->status)->toBe('verified')
        ->and(app(GraduationReviewService::class)->approvalBlockers($registration))->toHaveKey('documents.journal_loa')
        ->and(app(GraduationReviewService::class)->revisionBlockers($registration))->toBe([]);
});

test('modern decisions require notes and a rejected document for revision', function ($status, $notes) {
    expect(fn () => app(GraduationReviewService::class)->decide($this->reviewer, $this->registration,
        ['version' => 0, 'status' => $status, 'review_notes' => $notes]))->toThrow(ValidationException::class);
})->with([['rejected', ''], ['needs_review', ''], ['needs_review', 'Perbaiki']]);

test('modern approval requires every required document verified and present', function () {
    $service = app(GraduationReviewService::class);
    $payload = $this->registration->submitted_payload;
    $types = GraduationRequirements::documentTypes($payload, $this->registration->academic_snapshot);
    foreach ($types as $type => $label) {
        ($this->attach)($type, 'verified');
    }
    $first = $this->registration->documents()->first();
    Storage::disk('local')->delete($first->file_path);
    expect(fn () => $service->decide($this->reviewer, $this->registration, ['version' => 0,
        'status' => 'approved', 'is_free_of_sanction' => true]))->toThrow(ValidationException::class);
    Storage::disk('local')->put($first->file_path, '%PDF-test');
    $result = $service->decide($this->reviewer, $this->registration, ['version' => 0,
        'status' => 'approved', 'is_free_of_sanction' => true]);
    expect($result->status)->toBe('approved');
});

test('modern review rejects stale version and unauthorized actors', function () {
    $outsider = User::factory()->create();
    try {
        app(GraduationReviewService::class)->updatePlagiarism($outsider, $this->registration,
            ['version' => 0, 'article_plagiarism_percent' => 10, 'reason' => 'Manual']);
        $this->fail('Unauthorized correction succeeded');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(403);
    }
    try {
        app(GraduationReviewService::class)->decide($this->reviewer, $this->registration,
            ['version' => 99, 'status' => 'rejected', 'review_notes' => 'Ditolak']);
        $this->fail('Stale decision succeeded');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(409);
    }
});

test('modern approval requires sanction confirmation and honors confirmation', function () {
    $this->registration->forceFill(['honors_predicate' => 'cumlaude', 'submitted_payload' => ['honors_predicate' => 'cumlaude', 'predicate_criteria' => 'hki', 'diploma_biodata_accurate' => true]])->save();
    foreach (GraduationRequirements::documentTypes($this->registration->submitted_payload, $this->registration->academic_snapshot) as $type => $label) {
        ($this->attach)($type, 'verified');
    }
    $service = app(GraduationReviewService::class);
    foreach ([[], ['is_free_of_sanction' => true]] as $confirmations) {
        expect(fn () => $service->decide($this->reviewer, $this->registration,
            ['version' => 0, 'status' => 'approved'] + $confirmations))->toThrow(ValidationException::class);
    }
    $this->actingAs($this->reviewer)->get(route('admin.graduation-registrations.show', $this->registration))
        ->assertOk()->assertSee('value="confirm_approval"', false)
        ->assertDontSee('name="is_free_of_sanction"', false)
        ->assertDontSee('name="cumlaude_verified_by_admin"', false);
    $this->postJson(route('admin.graduation-registrations.review', $this->registration), [
        'version' => 0, 'action' => 'confirm_approval',
    ])->assertOk()->assertJsonPath('status', 'approved');
    expect($this->registration->fresh()->is_free_of_sanction)->toBeTrue()
        ->and($this->registration->fresh()->cumlaude_verified_by_admin)->toBeTrue();
});

test('modern admin detail presents wizard documents and corrections in the staff review layout', function () {
    $document = ($this->attach)('approval_sheet');
    $admission = $this->registration->academic_snapshot;
    $admission['ta2_krs'] = ['label' => 'KRS MK TA 2', 'value' => 'Sudah mengambil', 'passed' => true];
    $admission['snapshot'] = ['thesis_title_id' => 'Judul tersimpan saat pengajuan', 'gpa' => 3.58, 'level_3_status' => 'Memenuhi'];
    $admission['ta_waiver'] = ['public_id' => 'f8ffc276-72d7-4bfd-941b-ebcff14916ee', 'status' => 'verified'];
    $admission['language']['history'] = [
        ['type' => 'EPrT', 'score' => 460, 'test_date' => '2026-11-30', 'expires_at' => null, 'validity' => 'valid'],
        ['type' => 'EPrT', 'score' => 400, 'test_date' => '2024-11-30', 'expires_at' => '2025-11-30', 'validity' => 'expired'],
    ];
    $this->registration->forceFill(['academic_snapshot' => $admission])->save();
    $this->registration->logs()->create(['action' => 'submitted', 'from_status' => null, 'to_status' => 'submitted',
        'performed_by' => $this->reviewer->id, 'performed_at' => now(), 'notes' => 'Jejak pengiriman awal',
        'metadata' => ['key' => 'Metadata audit internal']]);
    $this->actingAs($this->reviewer)->get(route('admin.graduation-registrations.show', $this->registration))
        ->assertOk()->assertSee('Review Modern')->assertSee('1301200001')->assertSee('Informatika')->assertSee('Dikirim')
        ->assertSee('Dokumen pengajuan')->assertSee('Kelengkapan Dokumen')->assertSee('Predikat Kelulusan')
        ->assertSee('<details data-academic-detail', false)->assertSee('Data akademik saat pengajuan')
        ->assertSee('Judul tersimpan saat pengajuan')->assertSee('3,58')->assertSee('Sidang tingkat 3')
        ->assertSee('Persentase plagiasi buku TA')->assertSee('Persentase plagiasi artikel ilmiah')
        ->assertSee('Keputusan petugas')->assertSee('data-document-preview-modal', false)
        ->assertDontSee('Snapshot akademik')->assertDontSee('Persyaratan Akademik')
        ->assertDontSee('Riwayat Status')->assertDontSee('Data pengiriman asli mahasiswa')
        ->assertDontSee('Metadata audit internal')->assertSee('KRS MK TA 2')->assertSee('Sudah mengambil')
        ->assertSee('EPrT: 460')->assertSee('EPrT: 400')
        ->assertSee(route('graduation-ta-waivers.preview', $admission['ta_waiver']['public_id']))
        ->assertSee(route('graduation-registration-documents.review', $document))
        ->assertSee('data-yudisium-document-grid class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3"', false)
        ->assertSee('data-doc-verify', false)->assertSee('data-doc-reject', false)
        ->assertDontSee('Simpan penilaian dokumen')->assertDontSee('<select class="campus-select mt-1" name="status">', false)
        ->assertSee('name="version"', false)->assertSee('name="reason"', false);
});

test('staff document review returns to the same document card in the browser', function () {
    $document = ($this->attach)('approval_sheet');
    $page = route('admin.graduation-registrations.show', $this->registration);
    $action = route('graduation-registration-documents.review', $document);
    $fragment = '#review-document-'.$document->getRouteKey();

    $this->actingAs($this->reviewer)->get($page)->assertOk()
        ->assertSee('id="'.substr($fragment, 1).'"', false);
    $this->from($page)->post($action, ['version' => 0, 'status' => 'verified'])
        ->assertRedirect($page.$fragment);
    $this->from($page)->post($action, ['version' => 1, 'status' => 'rejected'])
        ->assertRedirect($page.$fragment)->assertSessionHasErrors('notes');
    $this->from($page)->post($action, ['version' => 1, 'status' => 'rejected', 'notes' => 'Tambahkan tanda tangan'])
        ->assertRedirect($page.$fragment);
    expect($document->fresh()->status)->toBe('rejected');
    $this->postJson($action, ['version' => 0, 'status' => 'verified'])->assertConflict();
});

test('staff can request yudisium revision again and review documents after the student deadline', function () {
    $this->period->update(['revision_open_at' => now()->subDays(3), 'revision_close_at' => now()->subSecond()]);
    foreach (GraduationRequirements::documentTypes($this->registration->submitted_payload, $this->registration->academic_snapshot) as $type => $label) {
        ($this->attach)($type, $type === 'approval_sheet' ? 'rejected' : 'verified');
    }
    $this->actingAs($this->reviewer);
    $url = route('admin.graduation-registrations.review', $this->registration);
    $this->postJson($url, ['version' => 0, 'status' => 'needs_review', 'review_notes' => 'Perbaiki pengesahan.'])
        ->assertOk()->assertJsonPath('status', 'needs_review');
    $this->get(route('admin.graduation-registrations.show', $this->registration))->assertOk()->assertSee('data-doc-reject', false);
    $document = $this->registration->documents()->where('document_type', 'approval_sheet')->firstOrFail();
    $this->postJson(route('graduation-registration-documents.review', $document), [
        'version' => 1, 'status' => 'rejected', 'notes' => 'Lengkapi tanda tangan.',
    ])->assertOk();
    $this->postJson($url, ['version' => 2, 'status' => 'needs_review', 'review_notes' => 'Lengkapi tanda tangan.'])
        ->assertOk()->assertJsonPath('status', 'needs_review');
    expect($this->registration->fresh()->lock_version)->toBe(3);

    $student = User::factory()->create(['email' => 'review-modern@test.local', 'username' => '1301200001']);
    foreach (['graduation_registration_read', 'graduation_registration_update'] as $permission) {
        $student->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $this->actingAs($student);
    $index = route('graduation-registrations.index');
    $receipt = route('graduation-registrations.show', $this->registration);
    $revision = route('graduation-drafts.revision', $this->registration);
    $this->get($index)->assertOk()->assertSee($receipt)
        ->assertSee(route('graduation-registrations.history', $this->registration))
        ->assertDontSee('Detail Revisi')->assertDontSee('Mulai revisi');
    $this->get(route('graduation-registrations.edit', $this->registration))->assertRedirect($receipt);
    $this->get($receipt)->assertOk()->assertDontSee('data-revise-registration', false);
    $this->postJson($revision)->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->getJson(route('graduation-registrations.history', $this->registration))
        ->assertOk()->assertJsonPath('data.0.actor', 'Akademik Kampus Telkom Surabaya');
    $this->period->update(['revision_close_at' => now()->addHour()]);
    $this->get($receipt)->assertOk()->assertSee('data-revise-registration', false);
    $this->postJson($revision)->assertCreated();
    $draft = GraduationRegistrationDraft::where('source_registration_id', $this->registration->id)->firstOrFail();
    $this->period->update(['revision_close_at' => now()->subSecond()]);
    $this->get(route('graduation-drafts.edit', $draft))->assertRedirect($receipt);
    $this->putJson(route('graduation-drafts.save-step', [$draft, 1]), ['version' => $draft->version])
        ->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->postJson(route('graduation-drafts.review.prepare', $draft), ['version' => $draft->version])
        ->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->postJson(route('graduation-drafts.submit', $draft), ['version' => $draft->version, 'declaration_accepted' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('draft');
    expect($draft->fresh()->version)->toBe($draft->version)
        ->and($this->registration->fresh()->status)->toBe('needs_review');
});

test('yudisium list status uses the same review transition and denies lecturers with a legacy review grant', function () {
    $url = route('admin.graduation-registrations.list-status');
    $id = $this->registration->id;
    $data = ['registrations' => [$id], 'versions' => [$id => 0], 'status' => 'rejected', 'review_notes' => 'Berkas belum sesuai.'];
    $lecturer = User::factory()->create();
    $lecturer->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Pelaksana', 'web'));
    $lecturer->givePermissionTo('graduation_registration_review');
    $this->actingAs($lecturer)->postJson($url, $data)->assertForbidden();
    $this->actingAs($this->reviewer)->postJson($url, $data)->assertRedirect();
    $this->postJson($url, ['registrations' => [$id], 'versions' => [$id => 0], 'status' => 'submitted'])->assertConflict();
    $this->postJson($url, ['registrations' => [$id], 'versions' => [$id => 1], 'status' => 'submitted'])->assertRedirect();
    expect($this->registration->fresh()->status)->toBe('submitted')
        ->and($this->registration->logs()->orderBy('id')->pluck('action')->all())->toBe(['rejected', 'reopened']);
});

test('review cannot reopen a previous rejection when a later yudisium application was already approved', function () {
    $old = $this->registration;
    $old->forceFill(['status' => 'rejected'])->save();
    $old->replicate()->forceFill(['status' => 'approved'])->save();
    $this->actingAs($this->reviewer);

    $this->postJson(route('admin.graduation-registrations.reopen', $old), ['version' => 0])->assertConflict();
    $this->postJson(route('admin.graduation-registrations.list-status'), [
        'registrations' => [$old->id], 'versions' => [$old->id => 0], 'status' => 'submitted',
    ])->assertConflict();
    expect($old->fresh()->status)->toBe('rejected')
        ->and($old->logs()->count())->toBe(0);
});
