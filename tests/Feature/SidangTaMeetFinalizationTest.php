<?php

use App\Models\AcademicPeriod;
use App\Models\Course;
use App\Models\SidangTaPeriod;
use App\Models\SidangTaRegistration;
use App\Models\SidangTaRegistrationDraft;
use App\Models\Student;
use App\Models\StudentCourse;
use App\Models\StudentEprt;
use App\Models\StudentTak;
use App\Models\User;
use App\Services\SidangTaAdmissionFacts;
use App\Services\StudentAcademicProfileImportService;
use App\Support\SidangTaMeetRequirements as Meet;
use App\Support\SidangTaReviewEligibility as Eligibility;
use App\Services\SidangTaReviewExport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\DomCrawler\Crawler;

beforeEach(function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-11-04 12:00:00', config('app.timezone')));
    Storage::fake('local');
    $this->user = User::factory()->create(['username' => '1202299056', 'email' => 'meet-final@test.local',
        'status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
    $this->student = Student::create(['student_number' => $this->user->username, 'name' => 'Meet Final',
        'email' => $this->user->email, 'academic_year' => 2022, 'study_program' => 'Informatika', 'status' => 'Aktif']);
    foreach (['read', 'create', 'update'] as $action) {
        $permission = Permission::firstOrCreate(['name' => 'sidang_ta_registration_'.$action, 'guard_name' => 'web']);
        $this->user->givePermissionTo($permission);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($this->user);
    $this->period = SidangTaPeriod::create(['name' => 'Meet Final', 'is_active' => true,
        'open_at' => now()->subDay(), 'close_at' => now()->addDay()]);
    AcademicPeriod::query()->update(['is_active' => false]);
    $academic = AcademicPeriod::create(['year' => '2026/2027', 'semester' => 1, 'label' => 'Meet Final KRS',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true]);
    $this->period->update(['academic_period_id' => $academic->id]);
    Course::create(['course_code' => 'MEET-FINAL56', 'name' => 'TUGAS AKHIR 2', 'academic_year' => '2026/2027',
        'semester_term' => 'GANJIL', 'study_program' => 'Informatika', 'class' => 'A', 'semester' => 8, 'credits' => 4]);
    StudentCourse::create(['student_number' => $this->student->student_number, 'course_code' => 'MEET-FINAL56',
        'course_name' => 'TUGAS AKHIR 2', 'course_class' => 'A', 'academic_year' => '2026/2027', 'semester' => 8,
        'academic_period_id' => $academic->id]);
    $this->meetDraft = function (string $mode = 'automatic', bool $accurate = true, bool $complete = true) {
        $rows = json_decode(file_get_contents(base_path('docs/fixtures/sidang-ta/03-profil-akademik-dummy.json')), true, 512, JSON_THROW_ON_ERROR)['data'];
        $row = $rows[$mode === 'waiver' ? 1 : ($mode === 'retest' ? 2 : 0)];
        $row['nim'] = $this->student->student_number;
        $row['nama'] = $this->student->name;
        if ($mode === 'unknown') $row['eprt'] = [];
        StudentEprt::where('student_number', $this->student->student_number)->delete();
        $result = app(StudentAcademicProfileImportService::class)->import([$row]);
        expect($result['errors'])->toBe([]);
        $draft = SidangTaRegistrationDraft::create(['owner_user_id' => $this->user->id,
            'student_number' => $this->student->student_number, 'sidang_ta_period_id' => $this->period->id,
            'requirements_version' => 2, 'payload' => ['student_phone' => '081234567890', 'parent_phone' => '081234567891',
                'graduation_payment_date' => today()->toDateString(), 'diploma_biodata_accurate' => $accurate,
                'pdm_submission_date' => $accurate ? null : today()->toDateString()]]);
        if ($complete) {
            foreach (Meet::allTypes($accurate, $mode) as $type) {
                $path = 'sidang_ta/drafts/'.$draft->id.'/'.$type.'.pdf';
                Storage::disk('local')->put($path, '%PDF-1.4 meet ui');
                $draft->documents()->create(['document_type' => $type, 'file_path' => $path,
                    'file_name' => $type.'.pdf', 'file_type' => 'pdf', 'file_size' => 16]);
            }
        }
        return $draft->fresh();
    };
    $this->markReviewed = function ($draft) {
        $this->postJson(route('sidang-ta-drafts.review', $draft), ['version' => $draft->fresh()->version])->assertOk();
        return $draft->fresh();
    };
    $this->submitMeet = function ($draft, ?int $version = null) {
        return $this->postJson(route('sidang-ta-registrations.store'), [
            'draft_id' => $draft->id, 'version' => $version ?? $draft->fresh()->version, 'action' => 'submit', 'declaration_accepted' => true,
        ]);
    };
    $this->setMode = function (string $mode) {
        StudentEprt::where('student_number', $this->student->student_number)->delete();
        if ($mode === 'unknown') return;
        $count = $mode === 'waiver' ? 3 : ($mode === 'retest' ? 2 : 1);
        foreach (range(1, $count) as $attempt) {
            StudentEprt::create(['student_number' => $this->student->student_number, 'category' => null,
                'total_score' => $mode === 'automatic' ? 450 : 449, 'attempt_number' => $attempt,
                'test_date' => today()->subDays(4 - $attempt)]);
        }
    };
    $this->asReviewer = function () {
        $permission = Permission::firstOrCreate(['name' => 'sidang_ta_registration_review', 'guard_name' => 'web']);
        $reviewer = User::factory()->create(['status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
        $reviewer->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($reviewer);
        return $reviewer;
    };
    $this->assertPreserved = function ($draft, array $paths) {
        expect($draft->fresh()->status)->toBe('active');
        expect($draft->documents()->count())->toBe(count($paths));
        expect(Storage::disk('local')->allFiles())->toBe($paths);
        expect(SidangTaRegistration::count())->toBe(0);
    };
});

afterEach(function () { $this->travelBack(); });

test('payment date is required and preserves the existing upload slot', function () {
    $draft = ($this->meetDraft)();
    $this->postJson(route('sidang-ta-drafts.steps.store', ['draft' => $draft, 'step' => 3]), [
        'version' => $draft->version, 'graduation_payment_date' => null,
    ])->assertUnprocessable()->assertJsonValidationErrors('graduation_payment_date');
    $draft = ($this->markReviewed)($draft);
    ($this->submitMeet)($draft)->assertSuccessful();
    $registration = SidangTaRegistration::firstOrFail();
    expect($registration->graduation_payment_date->toDateString())->toBe(today()->toDateString())
        ->and($registration->documents()->where('document_type', 'graduation_payment_proof')->value('status'))->toBe('pending');
});

test('meet_final_automatic_submission_transfers_seven_files_and_records_a_historical_decision', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)());
    $paths = Storage::disk('local')->allFiles();
    $id = ($this->submitMeet)($draft)->assertOk()->assertJsonPath('data.status', 'submitted')->json('data.id');
    $registration = SidangTaRegistration::findOrFail($id);
    expect($registration->requirements_version)->toBe(2);
    expect($registration->documents()->count())->toBe(7);
    expect($registration->documents()->where('status', 'pending')->count())->toBe(7);
    expect($draft->fresh()->status)->toBe('consumed');
    expect($draft->fresh()->submitted_registration_id)->toBe($id);
    expect($draft->documents()->count())->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBe($paths);
    expect($registration->logs()->count())->toBe(1);
    $snapshot = $registration->academic_snapshot;
    expect($snapshot['admission']['academic']['academic_passed'])->toBeTrue();
    expect($snapshot['admission']['eprt']['mode'])->toBe('automatic');
    expect($snapshot['admission']['checked_at'])->toBe(now()->toIso8601String());
    expect((int) $snapshot['tak_score'])->toBe(60);
    expect((int) $snapshot['passed_credits'])->toBe(120);
    expect((int) $snapshot['eprt_score'])->toBe(450);
    StudentTak::where('student_number', $this->student->student_number)->update(['total_points' => 0]);
    ($this->setMode)('waiver');
    expect($registration->fresh()->academic_snapshot)->toBe($snapshot);
    expect(Eligibility::requiredTypes($registration->fresh()))->toHaveCount(7);
    $crawler = new Crawler($this->get(route('sidang-ta-registrations.show', $registration))->assertOk()->assertDontSee('Riwayat status')->getContent());
    expect($crawler->filter('[data-snapshot-field="tak_score"]')->text(null, true))->toBe('60');
    expect($crawler->filter('[data-academic-detail]')->text(null, true))->not->toContain('academic_passed');
});

test('meet_final_waiver_submission_keeps_eight_files_and_a_readable_waiver_label', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)('waiver'));
    $id = ($this->submitMeet)($draft)->assertOk()->json('data.id');
    $registration = SidangTaRegistration::findOrFail($id);
    expect($registration->documents()->count())->toBe(8);
    expect($registration->academic_snapshot['admission']['eprt']['mode'])->toBe('waiver');
    $this->get(route('sidang-ta-registrations.show', $registration))->assertOk()->assertSee('Surat Permakluman EPRT');
    expect(Eligibility::requiredTypes($registration))->toContain(Meet::WAIVER);
});

test('meet_final_pdm_submission_keeps_six_files_and_only_the_selected_biodata_branch', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)('automatic', false));
    $id = ($this->submitMeet)($draft)->assertOk()->json('data.id');
    $registration = SidangTaRegistration::findOrFail($id);
    expect($registration->documents()->count())->toBe(6);
    expect($registration->documents()->whereIn('document_type', Meet::DIPLOMA)->exists())->toBeFalse();
    expect(Eligibility::groups($registration)['Biodata'])->toBe(Meet::PDM);
});

test('meet_final_rereads_each_academic_gate_after_review_and_preserves_the_draft', function (string $gate) {
    $draft = ($this->markReviewed)(($this->meetDraft)());
    $paths = Storage::disk('local')->allFiles();
    match ($gate) {
        'level_2_passed' => $this->student->sidangTingkat()->update(['tingkat_2' => false]),
        'ta2_registered' => StudentCourse::where('student_number', $this->student->student_number)->delete(),
        'skpi_approved' => $this->student->skpi()->firstOrFail()->update(['raw_data' => ['approval_status' => 'pending']]),
        'tak_score' => StudentTak::where('student_number', $this->student->student_number)->update(['total_points' => 59]),
        'passed_credits' => $this->student->courseIssues()->update(['credits_passed' => 119]),
    };
    ($this->submitMeet)($draft)->assertUnprocessable()->assertJsonValidationErrors('eligibility.'.$gate);
    ($this->assertPreserved)($draft, $paths);
    expect($draft->fresh()->reviewed_version)->toBe($draft->version);
})->with(['level_2_passed', 'ta2_registered', 'skpi_approved', 'tak_score', 'passed_credits']);

test('meet_final_missing_skpi_stays_unknown_and_cannot_be_forged_with_http_fields', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)());
    $paths = Storage::disk('local')->allFiles();
    $this->student->skpi()->delete();
    $this->postJson(route('sidang-ta-registrations.store'), ['draft_id' => $draft->id,
        'version' => $draft->version, 'action' => 'submit', 'declaration_accepted' => true, 'skpi_approved' => true, 'academic_passed' => true,
        'admission' => ['academic' => ['academic_passed' => true]]])
        ->assertUnprocessable()->assertJsonValidationErrors('eligibility.skpi_approved');
    ($this->assertPreserved)($draft, $paths);
});

test('meet_final_retest_and_unknown_eprt_block_only_submission', function (string $mode) {
    $draft = ($this->markReviewed)(($this->meetDraft)($mode));
    $paths = Storage::disk('local')->allFiles();
    $this->get(route('sidang-ta-drafts.preview', $draft))->assertOk();
    ($this->submitMeet)($draft)->assertUnprocessable()->assertJsonValidationErrors('eligibility.eprt');
    ($this->assertPreserved)($draft, $paths);
})->with(['retest', 'unknown']);

test('meet_final_new_waiver_requirement_after_review_requires_upload_and_another_review', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)());
    $paths = Storage::disk('local')->allFiles();
    ($this->setMode)('waiver');
    ($this->submitMeet)($draft)->assertUnprocessable()->assertJsonValidationErrors('draft');
    ($this->assertPreserved)($draft, $paths);
    $this->postJson(route('sidang-ta-drafts.steps.store', ['draft' => $draft, 'step' => 3]), [
        'version' => $draft->version, 'documents' => [Meet::WAIVER => UploadedFile::fake()->create('waiver.pdf', 100, 'application/pdf')],
    ])->assertOk();
    expect($draft->fresh()->reviewed_version)->toBeNull();
    ($this->submitMeet)($draft)->assertConflict();
    $draft = ($this->markReviewed)($draft->fresh());
    $id = ($this->submitMeet)($draft)->assertOk()->json('data.id');
    expect(SidangTaRegistration::findOrFail($id)->documents()->count())->toBe(8);
});

test('meet_final_qualifying_score_retires_only_the_obsolete_waiver_after_successful_submission', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)('waiver'));
    $waiver = $draft->documents()->where('document_type', Meet::WAIVER)->firstOrFail();
    $keep = $draft->documents()->where('document_type', 'thesis_draft')->firstOrFail()->file_path;
    ($this->setMode)('automatic');
    $id = ($this->submitMeet)($draft)->assertOk()->json('data.id');
    $registration = SidangTaRegistration::findOrFail($id);
    expect($registration->documents()->count())->toBe(7);
    expect($registration->documents()->where('document_type', Meet::WAIVER)->exists())->toBeFalse();
    expect($registration->academic_snapshot['admission']['eprt']['mode'])->toBe('automatic');
    Storage::disk('local')->assertMissing($waiver->file_path);
    Storage::disk('local')->assertExists($keep);
});

test('meet_final_failed_check_keeps_a_previously_uploaded_waiver', function (string $mode) {
    $draft = ($this->markReviewed)(($this->meetDraft)('waiver'));
    $paths = Storage::disk('local')->allFiles();
    ($this->setMode)($mode);
    ($this->submitMeet)($draft)->assertUnprocessable()->assertJsonValidationErrors('eligibility.eprt');
    ($this->assertPreserved)($draft, $paths);
    expect($draft->documents()->where('document_type', Meet::WAIVER)->exists())->toBeTrue();
})->with(['retest', 'unknown']);

test('meet_final_missing_file_is_reported_without_deleting_metadata_or_other_files', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)('waiver'));
    $document = $draft->documents()->where('document_type', Meet::WAIVER)->firstOrFail();
    Storage::disk('local')->delete($document->file_path);
    $paths = Storage::disk('local')->allFiles();
    ($this->submitMeet)($draft)->assertUnprocessable()->assertJsonValidationErrors('documents.'.Meet::WAIVER);
    expect($draft->fresh()->status)->toBe('active');
    expect($draft->documents()->count())->toBe(8);
    expect(Storage::disk('local')->allFiles())->toBe($paths);
    expect(SidangTaRegistration::count())->toBe(0);
});

test('meet_final_unreviewed_stale_and_closed_period_submissions_preserve_every_file', function () {
    $draft = ($this->meetDraft)();
    $paths = Storage::disk('local')->allFiles();
    ($this->submitMeet)($draft)->assertConflict();
    $draft = ($this->markReviewed)($draft);
    ($this->submitMeet)($draft, $draft->version + 1)->assertConflict();
    $this->period->update(['close_at' => now()->subSecond()]);
    ($this->submitMeet)($draft)->assertUnprocessable()->assertJsonValidationErrors('draft');
    ($this->assertPreserved)($draft, $paths);
});

test('meet_final_another_user_cannot_submit_the_owners_draft', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)());
    $paths = Storage::disk('local')->allFiles();
    $other = User::factory()->create(['status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
    $other->givePermissionTo('sidang_ta_registration_create');
    $this->actingAs($other);
    ($this->submitMeet)($draft)->assertForbidden();
    ($this->assertPreserved)($draft, $paths);
});

test('meet_final_consumed_replay_does_not_reread_gates_or_change_decision_and_audit', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)());
    $id = ($this->submitMeet)($draft)->assertOk()->json('data.id');
    $registration = SidangTaRegistration::findOrFail($id);
    $registration->update(['status' => 'approved']);
    $snapshot = $registration->academic_snapshot;
    $paths = Storage::disk('local')->allFiles();
    $this->student->skpi()->delete();
    $this->period->update(['close_at' => now()->subSecond()]);
    $this->mock(SidangTaAdmissionFacts::class)->shouldNotReceive('forStudent');
    ($this->submitMeet)($draft)->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.status', 'approved');
    expect($registration->fresh()->academic_snapshot)->toBe($snapshot);
    expect($registration->logs()->count())->toBe(1);
    expect(Storage::disk('local')->allFiles())->toBe($paths);
});

test('meet_final_required_files_and_snapshot_use_the_same_final_facts_result', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)('waiver'));
    $finalFacts = app(SidangTaAdmissionFacts::class)->forStudent($this->student);
    $this->mock(SidangTaAdmissionFacts::class)->shouldReceive('forStudent')->once()->andReturn($finalFacts);
    $id = ($this->submitMeet)($draft)->assertOk()->json('data.id');
    $registration = SidangTaRegistration::findOrFail($id);
    expect($registration->documents()->count())->toBe(8);
    $stored = $registration->academic_snapshot['admission']['eprt'];
    $expected = $finalFacts['eprt'];
    ksort($stored);
    ksort($expected);
    expect($stored)->toBe($expected);
});


test('meet_final_extra_legacy_document_is_rejected_without_retiring_any_file', function () {
    $draft = ($this->meetDraft)();
    $path = 'sidang_ta/drafts/'.$draft->id.'/obsolete.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4 obsolete');
    $draft->documents()->create(['document_type' => 'transcript_khs', 'file_path' => $path,
        'file_name' => 'obsolete.pdf', 'file_type' => 'pdf', 'file_size' => 17]);
    $draft = ($this->markReviewed)($draft);
    $paths = Storage::disk('local')->allFiles();
    ($this->submitMeet)($draft)->assertUnprocessable()->assertJsonValidationErrors('draft');
    ($this->assertPreserved)($draft, $paths);
});

test('meet_final_staff_can_read_export_and_verify_while_revision_requires_document_feedback', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)('waiver'));
    $id = ($this->submitMeet)($draft)->assertOk()->json('data.id');
    $registration = SidangTaRegistration::findOrFail($id);
    $snapshot = $registration->academic_snapshot;
    ($this->asReviewer)();
    $crawler = new Crawler($this->get(route('admin.sidang-ta-registrations.show', $registration))->assertOk()->getContent());
    expect($crawler->filter('[data-meet-review-held]')->count())->toBe(0);
    expect($crawler->filter('[data-ta-revision-blockers]')->count())->toBe(1);
    expect($crawler->filter('[data-ta-revision-blockers]')->text(null, true))->toContain('Tandai minimal satu dokumen');
    expect($crawler->filter('[data-ta-request-revision]')->getNode(0)->hasAttribute('disabled'))->toBeTrue();
    expect($crawler->filter('[data-doc-review-form]')->count())->toBe(8);
    expect($crawler->filter('form[action="'.route('admin.sidang-ta-registrations.review', $registration).'"]')->count())->toBe(1);
    expect($crawler->filter('a[data-document-preview]')->count())->toBe(8);
    $waiver = $registration->documents()->where('document_type', Meet::WAIVER)->firstOrFail();
    $this->get(route('sidang-ta-registration-documents.preview', $waiver))->assertOk();
    $row = (new Crawler($this->get(route('admin.sidang-ta-registrations.index'))->assertOk()->getContent()))
        ->filter('[data-ta-row="'.$id.'"]');
    expect($row->filter('[data-ta-doc]')->count())->toBe(8);
    expect($row->filter('[data-ta-doc="eprt_waiver_letter"]')->attr('title'))->toContain('Surat Permakluman EPRT');
    expect($row->filter('[data-ta-doc="level_2_result_capture"], [data-ta-doc="transcript_khs"]')->count())->toBe(0);
    $export = app(SidangTaReviewExport::class)->row($registration->fresh()->load(['documents', 'period']));
    expect($export)->toHaveKeys(['NIM', 'Status Pengajuan', 'Pembimbing 1', 'Pembimbing 2', 'Bukti Pembayaran Wisuda — Status']);
    expect($export['Surat Permakluman EPRT — Status'])->toBe('Menunggu verifikasi');
    expect($export['KRS Sidang TA 2'])->toBe('Terdaftar');
    expect(array_key_exists('KHS (PDF, SKS lulus minimal 120) — Status', $export))->toBeFalse();
    expect($export['Bukti Pengajuan PDM — Status'])->toBe('N/A');
    $this->postJson(route('admin.sidang-ta-registrations.documents.review', [
        'sidang_ta_registration' => $registration, 'document' => $waiver,
    ]), ['registration_version' => $registration->lock_version, 'status' => 'verified'])->assertOk();
    $this->postJson(route('admin.sidang-ta-registrations.review', $registration), [
        'registration_version' => $registration->fresh()->lock_version, 'action' => 'needs_review', 'review_notes' => 'Perbaiki',
    ])->assertUnprocessable()->assertJsonValidationErrors('action');
    expect($waiver->fresh()->status)->toBe('verified');
    expect($registration->fresh()->status)->toBe('submitted');
    expect($registration->fresh()->academic_snapshot)->toBe($snapshot);
    expect($registration->logs()->count())->toBe(2);
});

test('meet_final_unsupported_marker_one_blocks_submission_without_changing_files', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)('waiver'));
    $draft->update(['requirements_version' => 1]); // Persisted unsupported data, never client input.
    $before = $draft->fresh()->getAttributes();
    $documents = $draft->documents()->orderBy('id')->get()->toArray();
    $paths = Storage::disk('local')->allFiles();
    ($this->submitMeet)($draft)->assertConflict()->assertJsonPath('message', 'Persyaratan pengajuan tidak sesuai. Muat ulang atau hubungi petugas.');
    expect($draft->fresh()->getAttributes())->toBe($before);
    expect($draft->documents()->orderBy('id')->get()->toArray())->toBe($documents);
    ($this->assertPreserved)($draft, $paths);
});

test('meet_final_revision_start_rejects_an_incomplete_review_plan_without_changing_source_files', function () {
    $draft = ($this->markReviewed)(($this->meetDraft)('waiver'));
    $id = ($this->submitMeet)($draft)->assertOk()->json('data.id');
    $registration = SidangTaRegistration::findOrFail($id);
    $registration->update(['status' => 'needs_review']); // Simulate an incomplete server-side review plan.
    $snapshot = $registration->academic_snapshot;
    $paths = Storage::disk('local')->allFiles();
    $this->postJson(route('sidang-ta-drafts.revision', $registration))->assertUnprocessable()
        ->assertJsonValidationErrors('action');
    expect(SidangTaRegistrationDraft::where('source_registration_id', $id)->where('status', 'active')->count())->toBe(0);
    expect($registration->fresh()->status)->toBe('needs_review');
    expect($registration->fresh()->academic_snapshot)->toBe($snapshot);
    expect($registration->documents()->count())->toBe(8);
    expect($registration->documents()->where('status', 'pending')->count())->toBe(8);
    expect($registration->logs()->count())->toBe(1);
    expect(Storage::disk('local')->allFiles())->toBe($paths);
});

test('meet_final_revalidates_required_scalar_values_even_if_review_metadata_exists', function (string $field) {
    $draft = ($this->markReviewed)(($this->meetDraft)());
    $payload = $draft->payload;
    unset($payload[$field]);
    // Simulate inconsistent persisted data, not an allowed HTTP update.
    $draft->update(['payload' => $payload]);
    $paths = Storage::disk('local')->allFiles();
    ($this->submitMeet)($draft)->assertUnprocessable()->assertJsonValidationErrors('draft');
    ($this->assertPreserved)($draft, $paths);
})->with(['student_phone', 'graduation_payment_date', 'diploma_biodata_accurate']);


test('upload_limit_existing_eight_mb_draft_can_resume_review_and_submit_without_reupload', function () {
    $draft=($this->meetDraft)('automatic');
    $document=$draft->documents()->where('document_type','thesis_draft')->firstOrFail();
    $bytes=8*1024*1024;
    Storage::disk('local')->put($document->file_path,'%PDF-1.4'.str_repeat('x',$bytes-8));
    $document->update(['file_size'=>$bytes]);
    $originalPath=$document->file_path;
    $this->get(route('sidang-ta-drafts.edit',[$draft,'step'=>2]))->assertOk()
        ->assertSee('Maksimal 5 MB')->assertSee('Batas 5 MB hanya berlaku untuk unggahan baru atau pengganti.');
    $this->postJson(route('sidang-ta-drafts.steps.store',['draft'=>$draft,'step'=>2]),[
        'version'=>$draft->fresh()->version,'documents'=>[]])->assertOk();
    $draft=($this->markReviewed)($draft);
    $id=($this->submitMeet)($draft)->assertOk()->json('data.id');
    $final=SidangTaRegistration::findOrFail($id)->documents()->where('document_type','thesis_draft')->firstOrFail();
    expect($final->file_path)->toBe($originalPath)->and($final->file_size)->toBe($bytes);
    expect(Storage::disk('local')->size($originalPath))->toBe($bytes);
    $this->get(route('sidang-ta-registration-documents.download',$final))->assertDownload($final->file_name);
});

test('a student can complete the missing payment date during an otherwise valid revision', function () {
    $original = ($this->markReviewed)(($this->meetDraft)());
    $registration = SidangTaRegistration::findOrFail(($this->submitMeet)($original)->assertOk()->json('data.id'));
    $registration->update(['status' => 'needs_review', 'graduation_payment_date' => null]);
    $registration->documents()->update(['status' => 'verified']);
    $registration->documents()->where('document_type', 'graduation_payment_proof')->update([
        'status' => 'pending', 'payment_deferred_at' => now(),
    ]);
    $registration->documents()->where('document_type', 'thesis_draft')->update([
        'status' => 'rejected', 'notes' => 'Perbaiki buku TA.',
    ]);
    $id = $this->postJson(route('sidang-ta-drafts.revision', $registration))->assertCreated()->json('data.id');
    $revision = SidangTaRegistrationDraft::findOrFail($id);
    $this->postJson(route('sidang-ta-drafts.steps.store', ['draft' => $revision, 'step' => 2]), [
        'version' => $revision->version,
        'documents' => ['thesis_draft' => UploadedFile::fake()->create('perbaikan.pdf', 100, 'application/pdf')],
    ])->assertOk()->assertJsonPath('data.first_incomplete_step', 3);
    $html = $this->get(route('sidang-ta-drafts.edit', ['draft' => $revision, 'step' => 3]))->assertOk()->getContent();
    $input = (new \Symfony\Component\DomCrawler\Crawler($html))->filter('#graduation-payment-date')->getNode(0);
    expect($input->hasAttribute('required'))->toBeTrue()->and($input->hasAttribute('readonly'))->toBeFalse();
    $this->postJson(route('sidang-ta-drafts.steps.store', ['draft' => $revision, 'step' => 3]), [
        'version' => $revision->fresh()->version, 'graduation_payment_date' => today()->toDateString(),
    ])->assertOk()->assertJsonPath('data.first_incomplete_step', null);
    $revision = ($this->markReviewed)($revision);
    $this->putJson(route('sidang-ta-registrations.update', $registration), [
        'draft_id' => $revision->id, 'version' => $revision->version, 'action' => 'submit', 'declaration_accepted' => true,
    ])->assertOk();
    expect($registration->fresh()->graduation_payment_date?->toDateString())->toBe(today()->toDateString())
        ->and($registration->documents()->where('document_type', 'graduation_payment_proof')->firstOrFail()->payment_deferred_at)->not->toBeNull();
});

test('invalid calendar dates are rejected before save and if present in a reviewed draft', function (string $date) {
    $draft = ($this->markReviewed)(($this->meetDraft)());
    $version = $draft->version;
    $this->postJson(route('sidang-ta-drafts.steps.store', ['draft' => $draft, 'step' => 3]), [
        'version' => $version, 'graduation_payment_date' => $date,
    ])->assertUnprocessable()->assertJsonValidationErrors('graduation_payment_date');
    expect($draft->fresh()->version)->toBe($version)
        ->and($draft->fresh()->payload['graduation_payment_date'])->toBe(today()->toDateString());

    $draft->update(['payload' => array_replace($draft->payload, ['graduation_payment_date' => $date])]);
    ($this->submitMeet)($draft)->assertUnprocessable()->assertJsonValidationErrors('graduation_payment_date');
    expect(SidangTaRegistration::count())->toBe(0);
})->with(['2026-02-30', '2026/11/08', '2026-11-08T00:00:00', '0999-12-31', '9999-12-31']);
