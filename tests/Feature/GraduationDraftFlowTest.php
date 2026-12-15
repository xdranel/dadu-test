<?php

use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDraft;
use App\Models\Student;
use App\Models\StudentAcademicProfile;
use App\Models\StudentBasilaApproval;
use App\Models\StudentCourseIssue;
use App\Models\StudentFinalProject;
use App\Models\StudentFinalProjectGrade;
use App\Models\StudentSidangTingkat;
use App\Models\User;
use App\Services\GraduationDataSyncService;
use App\Services\GraduationReviewExport;
use App\Support\GraduationRequirements;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\YudisiumSidangTaEvidence;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-11 12:00:00', config('app.timezone')));
    Storage::fake('local');
    $this->owner101 = User::factory()->create(['username' => '1299100001', 'email' => 'yud101@mahasiswa.test',
        'status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
    foreach (['graduation_registration_read', 'graduation_registration_create', 'graduation_registration_update'] as $name) {
        $this->owner101->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($this->owner101);
    $this->student101 = Student::create(['student_number' => '1299100001', 'name' => 'Mahasiswa Yudisium Sintetis',
        'email' => $this->owner101->email, 'academic_year' => 2022, 'active_semester' => 8, 'study_program' => 'Informatika',
        'academic_advisor' => 'Dosen Wali', 'gpa' => 3.5, 'total_credits' => 144, 'status' => 'Aktif']);
    StudentAcademicProfile::create(['student_number' => $this->student101->student_number, 'groups' => [
        'academic' => ['gpa' => 3.5, 'passed_credits' => 144, 'level_2_passed' => true], 'tak' => ['score' => 60],
        'language' => ['score' => 460, 'attempts' => 1, 'type' => 'Online EPrT', 'history' => [
            ['jenis_tes' => 'Online EPrT', 'nilai' => 460, 'tanggal_tes' => '2026-10-01', 'kedaluwarsa' => '2028-10-01', 'status_berlaku' => 'Berlaku']]],
        'skpi' => ['status' => 'Disetujui', 'approved' => true], 'bpp' => ['status' => 'LUNAS', 'period' => '2627/1'],
    ]]);
    StudentSidangTingkat::create(['student_number' => $this->student101->student_number, 'tingkat_3' => true]);
    StudentBasilaApproval::create(['student_number' => $this->student101->student_number, 'status' => 'approved', 'photo_approval' => true]);
    StudentCourseIssue::create(['student_number' => $this->student101->student_number, 'credits_passed' => 144,
        'credits_remaining' => 0, 'failed_courses' => [], 'retaking_courses' => []]);
    StudentFinalProjectGrade::create(['student_number' => $this->student101->student_number, 'grade' => 'A']);
    StudentFinalProject::create(['student_number' => $this->student101->student_number, 'thesis_title_id' => 'Judul TA Sintetis',
        'thesis_title_en' => 'Synthetic Thesis', 'advisor_1' => 'Pembimbing Satu', 'advisor_2' => 'Pembimbing Dua',
        'examiner_1' => 'Penguji Satu', 'examiner_2' => 'Penguji Dua', 'exam_date' => '2026-10-30']);
    $this->ta101 = YudisiumSidangTaEvidence::registration($this->student101);
    YudisiumSidangTaEvidence::document($this->ta101);
    $this->period101 = GraduationPeriod::create(['name' => 'Yudisium November Sintetis', 'open_at' => now()->subDay(),
        'close_at' => now()->addDay(), 'revision_open_at' => now()->subDay(), 'revision_close_at' => now()->addDays(4),
        'is_active' => true, 'is_revision_active' => true, 'show_to_students' => true]);
    $this->start101 = function () {
        return $this->postJson('/dashboard/graduation-drafts', ['graduation_period_id' => $this->period101->id,
            'student_phone' => '081234567890', 'parent_phone' => '6281234567891'])->assertCreated()->json('data.id');
    };
    $this->save101 = function (string $id, int $step, array $fields) {
        $version = GraduationRegistrationDraft::findOrFail($id)->version;

        return $this->withHeaders(['Accept' => 'application/json'])->post('/dashboard/graduation-drafts/'.$id.'/steps/'.$step,
            $fields + ['_method' => 'PUT', 'version' => $version]);
    };
    $this->finish101 = function (array $patch = []) {
        $id = ($this->start101)();
        ($this->save101)($id, 1, ['student_phone' => '081234567890', 'parent_phone' => '6281234567891',
            'personal_email' => 'pribadi@gmail.com', 'title_accurate' => true])->assertOk();
        $files = [];
        foreach (['approval_sheet', 'final_thesis_book_full', 'revision_sheet_scan', 'ithenticate_book_result',
            'ithenticate_journal_result', 'library_clearance_letter', 'financial_clearance_letter', 'laboratory_clearance_letter',
            'diploma_biodata_statement', 'diploma_biodata_form'] as $type) {
            $files[$type] = UploadedFile::fake()->createWithContent($type.'.pdf', "%PDF-1.4\nsynthetic ".$type);
        }
        ($this->save101)($id, 2, array_replace(['revision_start_date' => '2026-11-01', 'revision_completion_date' => '2026-11-05',
            'book_plagiarism_percent' => 5, 'article_plagiarism_percent' => 3, 'diploma_biodata_accurate' => true,
            'documents' => $files], $patch))->assertOk();
        ($this->save101)($id, 3, ['honors_predicate' => 'none'])->assertOk();
        $version = GraduationRegistrationDraft::findOrFail($id)->version;
        $this->postJson('/dashboard/graduation-drafts/'.$id.'/review', ['version' => $version])->assertOk();

        return $id;
    };
    $this->submit101 = fn (string $id, array $patch = []) => $this->postJson('/dashboard/graduation-drafts/'.$id.'/submit',
        array_replace(['version' => GraduationRegistrationDraft::findOrFail($id)->version, 'declaration_accepted' => true], $patch));
});

afterEach(function () {
    $this->travelBack();
});

test('yud101 start persists a real draft without creating a submitted application', function () {
    $id = ($this->start101)();
    expect(GraduationRegistration::count())->toBe(0);
    $draft = GraduationRegistrationDraft::findOrFail($id);
    expect($draft->student_number)->toBe('1299100001')->and($draft->owner_user_id)->toBe($this->owner101->id)
        ->and((int) $draft->graduation_period_id)->toBe($this->period101->id)->and($draft->status)->toBe('active');
});

test('yud101 complete three stages review and consent submit snapshots and private files exactly once', function () {
    $this->ta101->update(['status' => 'approved']);
    $this->ta101->roomSchedule()->create(['student_number' => $this->student101->student_number, 'state' => 'completed', 'result_status' => 'passed']);
    $id = ($this->finish101)();
    ($this->submit101)($id, ['declaration_accepted' => false])->assertUnprocessable();
    $submitted = ($this->submit101)($id)->assertSuccessful()->json('data.id');
    $registration = GraduationRegistration::findOrFail($submitted);
    expect($registration->requirements_version)->toBe(2)->and($registration->status)->toBe('submitted');
    expect($registration->submitted_payload['personal_email'])->toBe('pribadi@gmail.com');
    expect($registration->academic_snapshot)->not->toBeEmpty();
    expect($registration->academic_snapshot['ta2_krs']['passed'])->toBeFalse();
    expect($registration->documents)->toHaveCount(10);
    foreach ($registration->documents as $document) {
        expect($document->storage_disk)->toBe('local');
        Storage::disk('local')->assertExists($document->file_path);
    }
    ($this->submit101)($id)->assertSuccessful();
    expect(GraduationRegistration::count())->toBe(1);
    expect($registration->logs()->where('action', 'submitted')->count())->toBe(1);
});

test('Yudisium rechecks deferred graduation payment at submit after the review page', function () {
    $this->ta101->update(['status' => 'approved']);
    $draft = ($this->finish101)();
    $this->ta101->documents()->where('document_type', 'graduation_payment_proof')
        ->update(['status' => 'pending', 'payment_deferred_at' => now()]);
    ($this->submit101)($draft)->assertUnprocessable()->assertJsonValidationErrors('eligibility.graduation_payment');
    expect(GraduationRegistration::count())->toBe(0);

    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('student_update', 'web'));
    $lecturer = User::factory()->create();
    $lecturer->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Pelaksana'));
    $lecturer->givePermissionTo(Permission::findOrCreate('student_update', 'web'));
    $editor = app(\App\Services\StudentAcademicDataEditor::class);
    $prepared = $editor->prepare($this->student101);
    $request = array_replace($prepared['values'], [
        'edit_version' => $prepared['editVersion'], 'graduation_payment_status' => 'LUNAS',
    ]);
    $url = route('students.academic-data.update', $this->student101);
    $this->actingAs($lecturer)->put($url, $request)->assertForbidden();
    $this->actingAs($admin)->put($url, $request)->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->owner101);
    ($this->submit101)($draft)->assertSuccessful();
});

test('student identity requires a linked student number or a verified email', function () {
    $context = app(\App\Services\SidangTaStudentContext::class);
    $owner = $this->owner101;
    $owner->forceFill(['email_verified_at' => null])->save();
    expect($context->studentFor($owner)->is($this->student101))->toBeTrue();

    $owner->update(['username' => 'unlinked-account']);
    expect(fn () => $context->studentFor($owner))->toThrow(\Illuminate\Validation\ValidationException::class);

    $owner->forceFill(['email_verified_at' => now()])->save();
    expect($context->studentFor($owner)->is($this->student101))->toBeTrue();
});

test('approved or passed yudisium blocks new submissions and saved drafts across periods', function (bool $passed) {
    $id = ($this->finish101)();
    $draft = GraduationRegistrationDraft::findOrFail($id);
    $filePaths = $draft->documents->pluck('file_path');
    $pastPeriod = GraduationPeriod::create([
        'name' => 'Yudisium Periode Sebelumnya',
        'open_at' => now()->subMonths(2),
        'close_at' => now()->subMonth(),
        'is_active' => false,
    ]);
    $approved = GraduationRegistration::create([
        'requirements_version' => 2,
        'student_number' => $this->student101->student_number,
        'student_name' => $this->student101->name,
        'graduation_period_id' => $pastPeriod->id,
        'graduation_period' => $pastPeriod->name,
        'status' => GraduationRegistration::STATUS_APPROVED,
    ]);

    if ($passed) {
        $approved->forceFill(['execution_result' => 'passed'])->save();
    }

    $historyUrl = route('graduation-registrations.show', $approved);
    $this->get(route('graduation-registrations.index'))->assertOk()
        ->assertDontSee('Pengajuan Yudisium Anda sudah disetujui.')
        ->assertDontSee('Lihat pengajuan disetujui')
        ->assertSee('Disetujui')
        ->assertSee($historyUrl, false)
        ->assertDontSee('data-registration-start', false)
        ->assertDontSee('Lanjutkan draft');
    $this->get($historyUrl)->assertOk();
    $this->get(route('graduation-registrations.create'))->assertRedirect($historyUrl);
    $this->get(route('graduation-drafts.edit', $draft))->assertRedirect($historyUrl);
    $this->get(route('graduation-drafts.review', $draft))->assertRedirect($historyUrl);
    $this->postJson(route('graduation-drafts.store'), ['graduation_period_id' => $this->period101->id])->assertConflict();
    ($this->save101)($id, 1, [])->assertConflict();
    $this->postJson(route('graduation-drafts.review.prepare', $draft), ['version' => $draft->version])->assertConflict();
    ($this->submit101)($id)->assertConflict();

    expect($draft->fresh()->status)->toBe('active')->and(GraduationRegistration::count())->toBe(1);
    foreach ($filePaths as $filePath) {
        Storage::disk('local')->assertExists($filePath);
    }

    $approved->update(['status' => GraduationRegistration::STATUS_REJECTED]);
    if ($passed) {
        $this->get(route('graduation-registrations.create'))->assertRedirect($historyUrl);
        ($this->submit101)($id)->assertConflict();

        return;
    }
    $this->get(route('graduation-registrations.create'))->assertRedirect(route('graduation-drafts.edit', $draft));
    ($this->submit101)($id)->assertSuccessful();
})->with(['approved' => false, 'passed' => true]);

test('an approved legacy yudisium prevents resubmission of an older application with or without a period change', function () {
    $student = $this->student101;
    $approved = GraduationRegistration::create(['student_number' => $student->student_number, 'student_name' => $student->name,
        'graduation_period' => 'Yudisium Lama', 'status' => GraduationRegistration::STATUS_APPROVED]);
    $legacy = GraduationRegistration::create(['student_number' => $student->student_number, 'student_name' => $student->name,
        'graduation_period' => 'Periode Revisi Lama', 'status' => GraduationRegistration::STATUS_NEEDS_REVIEW]);

    $this->putJson(route('graduation-registrations.update', $legacy), ['graduation_period' => $this->period101->name])
        ->assertConflict();
    $this->putJson(route('graduation-registrations.update', $legacy), [])->assertConflict();
    $this->postJson(route('graduation-registrations.sync-campus-data', $legacy))->assertConflict();
    $document = $legacy->documents()->create([
        'document_type' => 'approval_sheet', 'file_name' => 'lama.pdf', 'file_path' => 'graduation/lama.pdf',
        'file_size' => 23, 'file_type' => 'pdf', 'status' => 'rejected',
    ]);
    $this->deleteJson(route('graduation-registration-documents.destroy', $document))->assertConflict();
    expect($document->fresh())->not->toBeNull();
    $this->get(route('graduation-registrations.edit', $legacy))
        ->assertRedirect(route('graduation-registrations.show', $approved));
    expect($legacy->fresh()->graduation_period)->toBe('Periode Revisi Lama')
        ->and($legacy->fresh()->status)->toBe('needs_review')->and($legacy->logs()->count())->toBe(0);
});

test('approval freezes older yudisium revision drafts without adding records or removing history', function () {
    $student = $this->student101;
    $source = GraduationRegistration::create([
        'requirements_version' => 2, 'student_number' => $student->student_number,
        'student_name' => $student->name, 'graduation_period_id' => $this->period101->id,
        'graduation_period' => $this->period101->name, 'status' => GraduationRegistration::STATUS_NEEDS_REVIEW,
    ])->fresh();
    $id = $this->postJson(route('graduation-drafts.revision', $source))->assertCreated()->json('data.id');
    $draft = GraduationRegistrationDraft::findOrFail($id);
    $draft->update(['reviewed_version' => $draft->version]);
    $approved = GraduationRegistration::create([
        'requirements_version' => 2, 'student_number' => $student->student_number,
        'student_name' => $student->name, 'graduation_period_id' => $this->period101->id,
        'graduation_period' => $this->period101->name, 'status' => GraduationRegistration::STATUS_APPROVED,
    ]);
    $approvedUrl = route('graduation-registrations.show', $approved);

    $this->get(route('graduation-registrations.index'))->assertOk()->assertDontSee('Detail Revisi')->assertDontSee('Lanjutkan draft');
    $this->get(route('graduation-registrations.create'))->assertRedirect($approvedUrl);
    $this->get(route('graduation-registrations.edit', $source))->assertRedirect($approvedUrl);
    $this->get(route('graduation-drafts.edit', $draft))->assertRedirect($approvedUrl);
    $this->get(route('graduation-drafts.review', $draft))->assertRedirect($approvedUrl);
    $this->get(route('graduation-registrations.show', $source))->assertOk()
        ->assertDontSee(route('graduation-registrations.edit', $source), false);
    $this->postJson(route('graduation-drafts.revision', $source))->assertConflict();
    ($this->save101)($id, 1, [])->assertConflict();
    $this->postJson(route('graduation-drafts.review.prepare', $draft), ['version' => $draft->version])->assertConflict();
    ($this->submit101)($id)->assertConflict();

    expect(GraduationRegistration::count())->toBe(2)
        ->and($source->fresh()->status)->toBe('needs_review')->and($source->logs()->count())->toBe(0)
        ->and($draft->fresh()->status)->toBe('active');
});

test('yud101 validation rejects foreign ownership stale writes bad WA and invalid PDF', function () {
    $id = ($this->start101)();
    $this->putJson('/dashboard/graduation-drafts/'.$id.'/steps/1', ['version' => 0])->assertConflict();
    ($this->save101)($id, 1, ['student_phone' => '123456789', 'parent_phone' => '081234567891',
        'personal_email' => 'a@gmail.com', 'title_accurate' => true])->assertUnprocessable()->assertJsonValidationErrors('student_phone');
    ($this->save101)($id, 1, ['student_phone' => '081234567890', 'parent_phone' => '6281234567891',
        'personal_email' => 'a@gmail.com', 'title_accurate' => true])->assertOk();
    ($this->save101)($id, 2, ['documents' => ['approval_sheet' => UploadedFile::fake()->image('foto.jpg')]])
        ->assertUnprocessable()->assertJsonValidationErrors('documents.approval_sheet');
    $other = User::factory()->create(['status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
    $other->givePermissionTo('graduation_registration_read');
    $this->actingAs($other)->getJson('/dashboard/graduation-drafts/'.$id.'/edit')->assertForbidden();
});

test('draft document UUIDs keep media private and unsupported content downloads as an attachment', function () {
    $id = ($this->finish101)();
    $document = GraduationRegistrationDraft::findOrFail($id)->documents()->where('document_type', 'approval_sheet')->sole();
    $preview = route('graduation-draft-documents.preview', $document);
    expect(Str::isUuid($document->getRouteKey()))->toBeTrue();
    expect(array_intersect(['file_path', 'storage_disk', 'source_document_id'], array_keys($document->toArray())))->toBe([]);
    $this->get($preview)->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('graduation-draft-documents.preview', $document->id))->assertRedirect($preview);

    Storage::disk('local')->put($document->file_path, '<!doctype html><title>Format tidak didukung</title>');
    $this->get($preview)->assertOk()->assertHeader('Content-Type', 'application/octet-stream')
        ->assertDownload($document->file_name);

    $other = User::factory()->create(['status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
    $other->givePermissionTo('graduation_registration_read');
    $this->actingAs($other)->get($preview)->assertForbidden();
    $this->get(route('graduation-draft-documents.preview', $document->id))->assertForbidden()->assertHeaderMissing('Location');
    $this->get(route('graduation-draft-documents.download', $document))->assertForbidden();
});

test('yud101 submission rereads academic requirements without consuming draft or files on failure', function () {
    $id = ($this->finish101)();
    $draft = GraduationRegistrationDraft::findOrFail($id);
    $files = $draft->documents->pluck('file_path');
    $profile = StudentAcademicProfile::where('student_number', '1299100001')->firstOrFail();
    $groups = $profile->groups;
    $groups['tak']['score'] = 59;
    $profile->update(['groups' => $groups]);
    ($this->submit101)($id)->assertUnprocessable();
    expect($draft->fresh()->status)->toBe('active')->and(GraduationRegistration::count())->toBe(0);
    foreach ($files as $file) {
        Storage::disk('local')->assertExists($file);
    }
});

test('yudisium rejects plagiarism over 25 for both student inputs and accepts exactly 25', function () {
    $id = ($this->finish101)(['book_plagiarism_percent' => 25, 'article_plagiarism_percent' => 25]);
    ($this->save101)($id, 2, ['book_plagiarism_percent' => 25.01, 'article_plagiarism_percent' => 26])
        ->assertUnprocessable()->assertJsonValidationErrors(['book_plagiarism_percent', 'article_plagiarism_percent']);
    $reg = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    expect((float) $reg->article_plagiarism_percent)->toBe(25.0)->and($reg->status)->toBe('submitted');
});

test('yudisium allows S2 for Cumlaude and limits Summa to eligible journal indexes and criteria', function () {
    $id = ($this->finish101)();
    foreach (['hki', 'lomba'] as $criterion) {
        ($this->save101)($id, 3, ['honors_predicate' => 'summa_cumlaude', 'predicate_criteria' => $criterion])
            ->assertUnprocessable()->assertJsonValidationErrors('predicate_criteria');
    }
    ($this->save101)($id, 3, ['honors_predicate' => 'summa_cumlaude', 'predicate_criteria' => 'journal', 'journal_index' => 's2'])
        ->assertUnprocessable()->assertJsonValidationErrors('journal_index');
    ($this->save101)($id, 3, ['honors_predicate' => 'cumlaude', 'predicate_criteria' => 'journal', 'journal_index' => 's2'])
        ->assertOk();
});

test('yudisium requires a valid personal Gmail address and uses the Sidang TA contact message', function () {
    $id = ($this->start101)();
    ($this->save101)($id, 1, ['student_phone' => '+6281234567890', 'personal_email' => 'personal@example.test'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.student_phone.0', 'Nomor WA harus diawali 08 atau 628 dan berisi 8–15 digit angka (0–9).')
        ->assertJsonPath('errors.personal_email.0', 'Masukkan alamat Gmail yang valid, misalnya nama@gmail.com.');
    ($this->save101)($id, 1, ['personal_email' => 'personal+kampus@GMAIL.COM'])->assertOk();
});

test('yudisium requires a Google Scholar profile URL for an honors application', function () {
    $id = ($this->finish101)();
    foreach (['https://scholar.google.com/', 'https://scholar.google.com/citations?hl=id', 'https://scholar.google.com/citations?view_op=view_citation&user=Test'] as $url) {
        ($this->save101)($id, 3, ['honors_predicate' => 'cumlaude', 'scholar_url' => $url])
            ->assertUnprocessable()->assertJsonValidationErrors('scholar_url');
    }
    ($this->save101)($id, 3, ['honors_predicate' => 'cumlaude', 'scholar_url' => 'https://scholar.google.com/citations?hl=id&user=Test'])->assertOk();
});

test('yudisium shows a second upload when diploma biodata is accurate', function () {
    $id = ($this->start101)();
    ($this->save101)($id, 1, ['personal_email' => 'pribadi@gmail.com', 'title_accurate' => true])->assertOk();
    ($this->save101)($id, 2, ['diploma_biodata_accurate' => true])->assertOk();
    $this->get(route('graduation-drafts.edit', [$id, 'step' => 2]))->assertOk()
        ->assertSee('name="documents[diploma_biodata_form]"', false);
    $this->postJson(route('graduation-drafts.review.prepare', $id), ['version' => GraduationRegistrationDraft::findOrFail($id)->version])
        ->assertUnprocessable()->assertJsonValidationErrors(['documents.diploma_biodata_statement', 'documents.diploma_biodata_form']);
});

test('yudisium shows all language tests and reuses verified TA waivers with scoped preview access', function () {
    $profile = StudentAcademicProfile::where('student_number', $this->student101->student_number)->sole();
    $groups = $profile->groups;
    $groups['language'] = ['score' => 420, 'attempts' => 3, 'type' => 'Online EPrT', 'history' => [
        ['jenis_tes' => 'Online EPrT', 'nilai' => 410, 'tanggal_tes' => '2026-08-01', 'status_berlaku' => 'Tidak berlaku'],
        ['jenis_tes' => 'Online EPrT', 'nilai' => 415, 'tanggal_tes' => '2026-09-01', 'status_berlaku' => 'Berlaku'],
        ['jenis_tes' => 'Online EPrT', 'nilai' => 420, 'tanggal_tes' => '2026-10-01', 'status_berlaku' => 'Berlaku'],
    ]];
    $profile->update(['groups' => $groups]);
    $waiver = YudisiumSidangTaEvidence::document($this->ta101, 'eprt_waiver_letter');
    Storage::disk('local')->put($waiver->file_path, '%PDF-1.4');
    $id = ($this->finish101)();
    $url = route('graduation-ta-waivers.preview', $waiver->public_id);
    $this->get('/dashboard/graduation-drafts/'.$id.'/edit?step=2')->assertOk()
        ->assertSee('Online EPrT: 410')->assertSee('Online EPrT: 415')->assertSee('Online EPrT: 420')
        ->assertSee('Surat pemakluman EPRT dari Sidang TA')->assertSee($url)->assertDontSee('name="documents[language_waiver]"', false);
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $waiver->update(['status' => 'rejected']);
    ($this->submit101)($id)->assertUnprocessable()->assertJsonValidationErrors('documents.language_waiver');
    $waiver->update(['status' => 'verified']);
    $registration = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    expect($registration->academic_snapshot['ta_waiver']['public_id'])->toBe($waiver->public_id);
    expect($registration->documents()->where('document_type', 'language_waiver')->exists())->toBeFalse();

    $other = User::factory()->create(['status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
    $other->givePermissionTo('graduation_registration_read');
    Student::create(['student_number' => '1299100002', 'email' => $other->email, 'name' => 'Mahasiswa lain',
        'academic_year' => 2022, 'study_program' => 'Informatika', 'status' => 'Aktif']);
    $this->actingAs($other)->get($url)->assertForbidden();
    $other->givePermissionTo(Permission::findOrCreate('graduation_registration_review', 'web'));
    $this->actingAs($other->fresh())->get($url)->assertOk();
    $this->get(route('graduation-ta-waivers.preview', $this->ta101->documents()->where('document_type', 'graduation_payment_proof')->sole()->public_id))->assertNotFound();
});

test('yud101 revisions preserve verified files and replace only the requested rejected document', function () {
    $id = ($this->finish101)();
    $reg = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    $reg->documents()->update(['status' => 'verified']);
    $book = $reg->documents()->where('document_type', 'final_thesis_book_full')->firstOrFail();
    $book->update(['status' => 'rejected', 'notes' => 'Perbaiki buku']);
    $approval = $reg->documents()->where('document_type', 'approval_sheet')->firstOrFail();
    $protectedPath = $approval->file_path;
    $reg->update(['status' => 'needs_review', 'lock_version' => 1]);
    $revision = $this->postJson('/dashboard/graduation-registrations/'.$reg->id.'/revision-draft')->assertSuccessful()->json('data.id');
    ($this->save101)($revision, 2, ['documents' => ['approval_sheet' => UploadedFile::fake()->createWithContent('salah.pdf', '%PDF-1.4')]])->assertUnprocessable();
    Storage::disk('local')->assertExists($protectedPath);
    ($this->save101)($revision, 2, ['documents' => ['final_thesis_book_full' => UploadedFile::fake()->createWithContent('buku-revisi.pdf', '%PDF-1.4 revisi')]])->assertOk();
    $version = GraduationRegistrationDraft::findOrFail($revision)->version;
    $this->postJson('/dashboard/graduation-drafts/'.$revision.'/review', ['version' => $version])->assertOk();
    ($this->submit101)($revision)->assertSuccessful()->assertJsonPath('data.id', $reg->id);
    expect($approval->fresh()->file_path)->toBe($protectedPath)->and($reg->fresh()->status)->toBe('submitted');
    expect($reg->documents()->where('document_type', 'final_thesis_book_full')->firstOrFail()->file_name)->toBe('buku-revisi.pdf');
});

test('yud101 student home wizard review and receipt render without leaking actors or schedules into stages', function () {
    $this->ta101->update(['status' => 'approved']);
    $taForm = YudisiumSidangTaEvidence::document($this->ta101, 'diploma_biodata_form');
    Storage::disk('local')->put($taForm->file_path, '%PDF-1.4');
    $taFormPreview = route('graduation-ta-biodata.preview', $taForm);
    $this->get(route('graduation-registrations.index'))->assertOk()->assertSee('Pendaftaran Yudisium');
    $this->get(route('graduation-registrations.create'))->assertOk()->assertSee('Tahap 1 - Data Dasar');
    $id = ($this->finish101)();
    foreach ([1, 2, 3] as $step) {
        $this->get('/dashboard/graduation-drafts/'.$id.'/edit?step='.$step)->assertOk()->assertDontSee('data-period-schedule', false);
    }
    $this->get('/dashboard/graduation-drafts/'.$id.'/edit?step=2')
        ->assertSee('data-step="1" data-state="complete"', false)->assertDontSee('Tahap 1 ✓')->assertSee($taFormPreview);
    $this->get('/dashboard/graduation-drafts/'.$id.'/review')->assertOk()->assertSee($taFormPreview)
        ->assertSee('Saya MENYATAKAN bahwa seluruh berkas persyaratan yudisium telah saya periksa dan pastikan kelengkapan, keaslian, serta kesesuaiannya dengan ketentuan yang berlaku. Apabila ditemukan ketidaksesuaian berkas, saya bersedia untuk tidak diikutsertakan dalam yudisium periode ini.')
        ->assertSee(':disabled="!canConfirm" disabled', false);
    $response = $this->postJson('/dashboard/graduation-drafts/'.$id.'/submit', ['version' => GraduationRegistrationDraft::findOrFail($id)->version, 'declaration_accepted' => true])->assertSuccessful();
    $registration = GraduationRegistration::findOrFail($response->json('data.id'));
    $registration->logs()->create(['action' => 'article_plagiarism_updated', 'performed_at' => now(), 'notes' => 'Catatan audit internal']);
    $this->get(route('graduation-registrations.index'))->assertOk()->assertSee('Tanggal Pengajuan')->assertSee('Lihat pengajuan aktif')
        ->assertSee(route('graduation-registrations.history', $registration));
    $this->get(route('graduation-registrations.history', $registration), ['Accept' => 'text/html'])->assertOk()
        ->assertSee('data-student-timeline', false)->assertSee('Pengajuan pendaftaran Yudisium dikirim')
        ->assertDontSee('Catatan audit internal');
    $registration->update(['review_notes' => 'Catatan dari peninjauan sebelumnya']);
    $receipt = $this->get(route('graduation-registrations.show', $registration))->assertOk()->assertSee('Detail Pendaftaran Yudisium')
        ->assertSee('Dokumen yang diunggah')->assertDontSee('Pengajuan pendaftaran Yudisium dikirim')
        ->assertSee('data-yudisium-summary', false)->assertSee('Data pendaftaran')
        ->assertSee('Data akademik saat pengajuan')->assertSee('Judul TA Sintetis')->assertSee('Menunggu peninjauan')
        ->assertSee('data-document-preview-modal', false)->assertDontSee('Catatan audit internal');
    $html = new \Symfony\Component\DomCrawler\Crawler($receipt->getContent());
    expect($html->filter('details[data-academic-detail][open]')->count())->toBe(0)
        ->and($html->filter('[data-yudisium-review-notes].bg-slate-50')->count())->toBe(1)
        ->and($html->filter('[data-final-documents] .bg-amber-50')->count())->toBe(0)
        ->and($html->filter('[data-final-documents] [data-student-document-state]')->count())->toBeGreaterThan(0);
});

test('the academic panel lists courses as readable bullets', function () {
    StudentCourseIssue::where('student_number', $this->student101->student_number)->firstOrFail()->update([
        'retaking_courses' => ['["MK01 - Contoh Satu (D, Semester 3)","MK02 - Contoh Dua"]'],
        'failed_courses' => [['kode_mk' => 'MK03', 'nama_mk' => 'Contoh Tiga']],
    ]);

    $page = $this->get(route('graduation-registrations.create'))->assertOk();
    $html = new \Symfony\Component\DomCrawler\Crawler($page->getContent());
    expect($html->filter('[data-academic-panel] details ul.list-disc li')->each(fn ($node) => $node->text()))
        ->toBe(['MK01 - Contoh Satu (D, Semester 3)', 'MK02 - Contoh Dua', 'MK03 · Contoh Tiga']);
});

test('yud101 later steps stay locked until previous steps are complete', function () {
    $id = ($this->start101)();
    $url = '/dashboard/graduation-drafts/'.$id.'/edit';
    $this->get($url.'?step=1')->assertOk()->assertSee('data-state="locked"', false)->assertDontSee('Hapus draft');
    $this->get($url.'?step=3')->assertRedirect($url.'?step=1');
    ($this->save101)($id, 2, [])->assertUnprocessable()->assertJsonValidationErrors('step');
    ($this->save101)($id, 1, ['student_phone' => '081234567890', 'parent_phone' => '6281234567891',
        'personal_email' => 'pribadi@gmail.com', 'title_accurate' => true])->assertOk();
    $this->get($url.'?step=2')->assertOk();
    $this->get($url.'?step=3')->assertRedirect($url.'?step=2');
    ($this->save101)($id, 3, ['honors_predicate' => 'none'])->assertUnprocessable()->assertJsonValidationErrors('step');
});

test('yud101 verified conditional evidence survives revision when the latest requirement changes', function () {
    $id = ($this->finish101)();
    $reg = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    $path = 'graduation/historical-waiver.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4');
    $waiver = $reg->documents()->create(['document_type' => 'language_waiver', 'file_name' => 'waiver.pdf', 'file_path' => $path, 'file_size' => 8, 'file_type' => 'pdf', 'storage_disk' => 'local', 'status' => 'verified']);
    $reg->documents()->where('document_type', '!=', 'approval_sheet')->update(['status' => 'verified']);
    $reg->documents()->where('document_type', 'approval_sheet')->update(['status' => 'rejected', 'notes' => 'Perbaiki']);
    $reg->update(['status' => 'needs_review', 'lock_version' => 1]);
    $revision = $this->postJson('/dashboard/graduation-registrations/'.$reg->id.'/revision-draft')->assertSuccessful()->json('data.id');
    ($this->save101)($revision, 2, ['documents' => ['approval_sheet' => UploadedFile::fake()->createWithContent('perbaikan.pdf', '%PDF-1.4')]])->assertOk();
    $this->postJson('/dashboard/graduation-drafts/'.$revision.'/review', ['version' => GraduationRegistrationDraft::findOrFail($revision)->version])->assertOk();
    ($this->submit101)($revision)->assertSuccessful();
    expect($waiver->fresh())->not->toBeNull();
    Storage::disk('local')->assertExists($path);
});

test('a historical yudisium revision accepts its existing contact and biodata documents', function () {
    $id = ($this->finish101)();
    $reg = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    $snapshot = $reg->academic_snapshot;
    unset($snapshot['current_requirements']);
    $reg->update(['status' => 'needs_review', 'lock_version' => 1, 'academic_snapshot' => $snapshot,
        'submitted_payload' => array_replace($reg->submitted_payload, ['personal_email' => 'existing@example.test'])]);
    $reg->documents()->where('document_type', 'diploma_biodata_form')->delete();
    $reg->documents()->update(['status' => 'verified']);
    $reg->documents()->where('document_type', 'approval_sheet')->update(['status' => 'rejected']);

    $revision = $this->postJson(route('graduation-drafts.revision', $reg))->assertSuccessful()->json('data.id');
    ($this->save101)($revision, 1, ['personal_email' => 'another@example.test'])->assertUnprocessable()->assertJsonValidationErrors('personal_email');
    ($this->save101)($revision, 1, ['personal_email' => 'existing@example.test'])->assertOk();
    ($this->save101)($revision, 2, ['documents' => ['approval_sheet' => UploadedFile::fake()->createWithContent('approval-new.pdf', '%PDF-1.4')]])->assertOk();
    $this->postJson(route('graduation-drafts.review.prepare', $revision), ['version' => GraduationRegistrationDraft::findOrFail($revision)->version])->assertOk();
    ($this->submit101)($revision)->assertSuccessful();
    expect($reg->fresh()->documents()->where('document_type', 'diploma_biodata_form')->exists())->toBeFalse();
});

test('yud101 rejected biodata statement permits conditional PDM correction without replacing verified documents', function () {
    $id = ($this->finish101)();
    $reg = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    $reg->documents()->update(['status' => 'verified']);
    $reg->documents()->where('document_type', 'diploma_biodata_statement')->update(['status' => 'rejected', 'notes' => 'Ajukan PDM']);
    $reg->update(['status' => 'needs_review', 'lock_version' => 1]);
    $revision = $this->postJson('/dashboard/graduation-registrations/'.$reg->id.'/revision-draft')->assertSuccessful()->json('data.id');
    ($this->save101)($revision, 2, ['diploma_biodata_accurate' => false, 'pdm_submission_date' => '2026-11-10', 'documents' => [
        'pdm_submission_proof' => UploadedFile::fake()->createWithContent('pdm.pdf', '%PDF-1.4')]])->assertOk();
    $this->postJson('/dashboard/graduation-drafts/'.$revision.'/review', ['version' => GraduationRegistrationDraft::findOrFail($revision)->version])->assertOk();
    ($this->submit101)($revision)->assertSuccessful();
    expect($reg->fresh()->submitted_payload['diploma_biodata_accurate'])->toBeFalse();
    expect($reg->documents()->where('document_type', 'diploma_biodata_statement')->exists())->toBeFalse();
});

test('yud101 conditional honors requirements save and export the chosen criterion', function (string $criterion, array $fields, array $types) {
    $id = ($this->finish101)();
    $files = [];
    foreach ($types as $type) {
        $files[$type] = UploadedFile::fake()->createWithContent($type.'.pdf', '%PDF-1.4');
    }
    ($this->save101)($id, 3, ['honors_predicate' => 'cumlaude', 'predicate_criteria' => $criterion, 'documents' => $files,
        'scholar_url' => 'https://scholar.google.com/citations?user=Test'] + $fields)->assertOk();
    $this->postJson('/dashboard/graduation-drafts/'.$id.'/review', ['version' => GraduationRegistrationDraft::findOrFail($id)->version])->assertOk();
    $reg = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    expect($reg->predicate_criteria)->toBe($criterion)->and($reg->documents)->toHaveCount(10 + count($types));
    $row = app(GraduationReviewExport::class)->row($reg);
    foreach ($types as $type) {
        $label = match ($type) {
            'hki_validation_form' => 'Form validasi unit riset dan kerja sama',
            'journal_validation_form' => 'Form validasi publikasi dari unit riset dan kerja sama',
            default => GraduationRequirements::allDocumentLabels()[$type],
        };
        expect($row[$label.' — Tautan PDF'])->toContain('graduation-registration-documents/');
    }
})->with([
    'hki' => ['hki', ['hki_type' => 'Program komputer', 'hki_partner_type' => 'UMKM', 'partner_name' => 'Mitra Sintetis'], ['hki_validation_form', 'hki_certificate', 'hki_partner_implementation']],
    'lomba' => ['lomba', ['competition_level' => 'Nasional', 'competition_achievement' => '1', 'competition_organizer' => 'Penyelenggara', 'competition_date' => '2026-10-01'], ['competition_verification', 'competition_certificate']],
    'journal when unpublished' => ['journal', ['journal_name' => 'Jurnal', 'journal_url' => 'https://example.test/journal', 'journal_index' => 'q1', 'is_published' => false], ['journal_scopus_index', 'journal_loa', 'journal_validation_form', 'journal_completion_statement', 'journal_reviewer_revision']],
    'journal when published' => ['journal', ['journal_name' => 'Jurnal', 'journal_url' => 'https://example.test/journal', 'journal_index' => 'q2', 'is_published' => true], ['journal_scopus_index', 'journal_loa', 'journal_validation_form', 'journal_published_article', 'journal_reviewer_revision']],
    'conference' => ['conference', ['conference_name' => 'Konferensi', 'conference_url' => 'https://example.test/conference', 'conference_edition' => 2, 'is_published' => true], ['conference_scopus_index', 'conference_loa', 'conference_reviewer_revision', 'conference_presentation_evidence']],
    'conference-unpublished' => ['conference', ['conference_name' => 'Konferensi', 'conference_url' => 'https://example.test/conference', 'conference_edition' => 2, 'is_published' => false], ['conference_scopus_index', 'conference_loa', 'conference_reviewer_revision', 'conference_completion_statement']],
]);

test('yud101 incomplete title PDM and honors branches cannot bypass review or consent', function () {
    $id = ($this->finish101)();
    ($this->save101)($id, 3, ['honors_predicate' => 'summa_cumlaude', 'predicate_criteria' => 'conference', 'conference_edition' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('conference_edition');
    ($this->save101)($id, 1, ['title_accurate' => false, 'title_update_status' => 'not_processed_laa'])->assertOk();
    $this->postJson('/dashboard/graduation-drafts/'.$id.'/review', ['version' => GraduationRegistrationDraft::findOrFail($id)->version])->assertUnprocessable()->assertJsonValidationErrors('title_update_date');
    ($this->save101)($id, 1, ['title_update_date' => '2026-11-01'])->assertOk();
    ($this->save101)($id, 2, ['diploma_biodata_accurate' => false])->assertOk();
    $this->postJson('/dashboard/graduation-drafts/'.$id.'/review', ['version' => GraduationRegistrationDraft::findOrFail($id)->version])->assertUnprocessable()->assertJsonValidationErrors(['pdm_submission_date', 'documents.pdm_submission_proof']);
    ($this->submit101)($id)->assertConflict();
});

test('yud101 old direct submission route cannot bypass the three stage requirements', function () {
    $this->post(route('graduation-registrations.store'), ['graduation_period' => $this->period101->name])->assertRedirect(route('graduation-registrations.create'));
    expect(GraduationRegistration::count())->toBe(0);
});

test('yud101 finalization preserves immutable snapshots across campus resync and protected media checks ownership', function () {
    $id = ($this->finish101)();
    $reg = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    $before = $reg->academic_snapshot;
    expect(app(GraduationDataSyncService::class)->syncRegistrationData($reg, $this->owner101->id))->toBeFalse();
    expect($reg->fresh()->academic_snapshot)->toBe($before);
    $doc = $reg->documents->first();
    $this->get(route('graduation-registration-documents.download', $doc))->assertOk();
    $other = User::factory()->create(['username' => '1299199999', 'email' => 'other-yud@example.test', 'status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
    Student::create(['student_number' => '1299199999', 'name' => 'Lain', 'study_program' => 'Informatika', 'email' => $other->email, 'academic_year' => 2022, 'status' => 'Aktif']);
    $other->givePermissionTo('graduation_registration_read');
    $this->actingAs($other)->get(route('graduation-registration-documents.download', $doc))->assertForbidden();
});

test('yud101 upload rollback removes newly written files without changing original metadata', function () {
    $id = ($this->finish101)();
    $draft = GraduationRegistrationDraft::findOrFail($id);
    $before = $draft->documents->pluck('file_path')->all();
    DB::beginTransaction();
    try {
        ($this->save101)($id, 2, ['documents' => ['approval_sheet' => UploadedFile::fake()->createWithContent('replacement.pdf', '%PDF-1.4')]])->assertOk();
    } finally {
        DB::rollBack();
    }
    expect($draft->fresh()->documents->pluck('file_path')->all())->toBe($before);
    expect(Storage::disk('local')->allFiles())->toHaveCount(count($before));
});

test('yud101 admin deletion cleans private application and owned revision files after commit', function () {
    $id = ($this->finish101)();
    $reg = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    $paths = $reg->documents->pluck('file_path');
    $actor = User::factory()->create(['status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
    foreach (['graduation_registration_review', 'graduation_registration_delete'] as $name) {
        $actor->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }
    $this->actingAs($actor)->delete(route('admin.graduation-registrations.destroy', $reg))->assertRedirect();
    expect($reg->fresh())->toBeNull();
    foreach ($paths as $path) {
        Storage::disk('local')->assertMissing($path);
    }
});

test('yud101 unrelated revision preserves original student percentage and current staff correction separately', function () {
    $id = ($this->finish101)();
    $reg = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    $reg->documents()->update(['status' => 'verified']);
    $reg->documents()->where('document_type', 'approval_sheet')->update(['status' => 'rejected', 'notes' => 'Perbaiki pengesahan']);
    $reg->update(['article_plagiarism_percent' => 8, 'book_plagiarism_percent' => 10, 'status' => 'needs_review', 'lock_version' => 1]);
    $revision = $this->postJson('/dashboard/graduation-registrations/'.$reg->id.'/revision-draft')->assertSuccessful()->json('data.id');
    ($this->save101)($revision, 2, ['documents' => ['approval_sheet' => UploadedFile::fake()->createWithContent('pengesahan.pdf', '%PDF-1.4')]])->assertOk();
    $this->postJson('/dashboard/graduation-drafts/'.$revision.'/review', ['version' => GraduationRegistrationDraft::findOrFail($revision)->version])->assertOk();
    ($this->submit101)($revision)->assertSuccessful();
    $reg->refresh();
    expect((float) $reg->submitted_payload['article_plagiarism_percent'])->toBe(3.0)->and((float) $reg->article_plagiarism_percent)->toBe(8.0);
    expect((float) $reg->submitted_payload['book_plagiarism_percent'])->toBe(5.0)->and((float) $reg->book_plagiarism_percent)->toBe(10.0);
    $row = app(GraduationReviewExport::class)->row($reg);
    expect($row['Plagiasi Artikel — Nilai Awal Mahasiswa'])->toBe('3')->and((float) $row['Plagiasi Artikel — Nilai Peninjauan'])->toBe(8.0);
});

test('yud101 stale revision can be discarded through student UI and restarted without losing final files', function () {
    $id = ($this->finish101)();
    $reg = GraduationRegistration::findOrFail(($this->submit101)($id)->assertSuccessful()->json('data.id'));
    $reg->documents()->update(['status' => 'verified']);
    $reg->documents()->where('document_type', 'approval_sheet')->update(['status' => 'rejected', 'notes' => 'Perbaiki']);
    $reg->update(['status' => 'needs_review', 'lock_version' => 1]);
    $revision = $this->postJson('/dashboard/graduation-registrations/'.$reg->id.'/revision-draft')->assertSuccessful()->json('data.id');
    $draft = GraduationRegistrationDraft::findOrFail($revision);
    $reg->increment('lock_version');
    $this->postJson('/dashboard/graduation-registrations/'.$reg->id.'/revision-draft')->assertConflict();
    $this->get(route('graduation-registrations.edit', $reg))->assertOk()->assertSee('Hapus draft revisi')->assertSee(route('graduation-drafts.destroy', $draft), false);
    $this->deleteJson(route('graduation-drafts.destroy', $draft), ['version' => $draft->version])->assertNoContent();
    foreach ($reg->documents as $doc) {
        Storage::disk('local')->assertExists($doc->file_path);
    }
    $this->postJson('/dashboard/graduation-registrations/'.$reg->id.'/revision-draft')->assertSuccessful();
});

test('an inactive academic semester blocks yudisium draft routes until the semester is reactivated', function () {
    $semester = \App\Models\AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $this->period101->update(['academic_period_id' => $semester->id]);
    $id = ($this->start101)();
    $semester->update(['is_active' => false]);

    $this->get(route('graduation-registrations.index'))->assertOk()->assertDontSee('Mulai Pendaftaran')->assertDontSee('Lanjutkan draft');
    $this->get(route('graduation-drafts.edit', $id))->assertRedirect(route('graduation-registrations.index'));
    $this->postJson(route('graduation-drafts.store'), ['graduation_period_id' => $this->period101->id])
        ->assertUnprocessable()->assertJsonValidationErrors('draft');
    ($this->save101)($id, 1, [])->assertUnprocessable()->assertJsonValidationErrors('draft');

    $semester->update(['is_active' => true]);
    $this->get(route('graduation-drafts.edit', $id))->assertOk();
});

test('legacy yudisium revisions cannot change the original period or write after its deadline', function () {
    $legacy = GraduationRegistration::create([
        'student_number' => $this->student101->student_number, 'student_name' => $this->student101->name,
        'graduation_period_id' => $this->period101->id, 'graduation_period' => $this->period101->name,
        'status' => GraduationRegistration::STATUS_NEEDS_REVIEW,
    ]);
    $this->period101->update(['is_revision_active' => true, 'revision_open_at' => now()->subDays(2),
        'revision_close_at' => now()->subSecond()]);
    $payload = ['graduation_period' => 'Periode buatan dari form', 'student_phone' => '081234567891'];

    $this->putJson(route('graduation-registrations.update', $legacy), $payload)->assertUnprocessable();
    $this->postJson(route('graduation-registrations.sync-campus-data', $legacy))->assertUnprocessable();
    expect($legacy->fresh()->status)->toBe('needs_review')->and($legacy->logs()->count())->toBe(0);

    $this->period101->update(['revision_close_at' => now()->addHour()]);
    $this->putJson(route('graduation-registrations.update', $legacy), $payload)->assertRedirect();
    expect($legacy->fresh()->graduation_period)->toBe($this->period101->name)
        ->and($legacy->fresh()->graduation_period_id)->toBe($this->period101->id);
});

test('student can submit yudisium without a DADU sidang after authorized staff confirm paid wisuda', function () {
    $this->ta101->documents()->delete();
    $this->ta101->delete();
    $id = ($this->finish101)();

    $payment = \App\Models\StudentGraduationPayment::create([
        'student_number' => $this->student101->student_number, 'payment_type' => 'wisuda', 'status' => 'LUNAS',
    ]);
    ($this->submit101)($id)->assertUnprocessable()->assertJsonValidationErrors('eligibility.graduation_payment');

    $editor = app(\App\Services\StudentAcademicDataEditor::class);
    $prepared = $editor->prepare($this->student101);
    $staff = User::factory()->create(['name' => 'Petugas Internal Audit Yudisium']);
    $staff->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Akademik'));
    $editor->save($this->student101, array_replace($prepared['values'], [
        'edit_version' => $prepared['editVersion'], 'confirm_graduation_payment' => true,
        'edit_note' => 'Rincian audit internal pembayaran mahasiswa.',
    ]), $staff);

    $this->get(route('graduation-drafts.edit', $id))->assertOk()
        ->assertSee('LUNAS · Dikonfirmasi di Data Akademik')
        ->assertDontSee($staff->name)
        ->assertDontSee('Rincian audit internal pembayaran mahasiswa.')
        ->assertDontSee('riwayat-konfirmasi-wisuda', false)
        ->assertDontSee('riwayat-catatan-koreksi', false);
    $this->get(route('students.academic-data.edit', $this->student101))->assertForbidden();
    expect($payment->fresh()->explicitly_confirmed_at)->not->toBeNull();
    ($this->submit101)($id)->assertOk()->assertJsonPath('data.status', 'submitted');
    expect(GraduationRegistration::sole()->academic_snapshot['checks']['graduation_payment']['passed'])->toBeTrue();
});

test('legacy yudisium revisions require authoritative payment and course data before resubmission', function () {
    $this->ta101->documents()->delete();
    $this->ta101->delete();
    \App\Models\StudentGraduationPayment::create([
        'student_number' => $this->student101->student_number, 'payment_type' => 'wisuda', 'status' => 'LUNAS',
    ]);
    $this->student101->courseIssues()->update(['failed_courses' => null]);
    $legacy = GraduationRegistration::create([
        'student_number' => $this->student101->student_number, 'student_name' => $this->student101->name,
        'graduation_period_id' => $this->period101->id, 'graduation_period' => $this->period101->name,
        'status' => GraduationRegistration::STATUS_NEEDS_REVIEW,
    ]);
    $url = route('graduation-registrations.update', $legacy);
    $payload = [
        'graduation_period' => $this->period101->name, 'student_phone' => '081234567890',
        'parent_phone' => '081234567891', 'personal_email' => 'pribadi@gmail.com',
        'revision_completion_date' => '2026-11-01', 'revision_deadline' => '2026-11-01',
    ];

    $this->putJson($url, $payload + ['action' => 'submit'])->assertUnprocessable()
        ->assertJsonValidationErrors(['eligibility.graduation_payment', 'eligibility.failed_courses']);
    expect($legacy->fresh()->status)->toBe('needs_review')->and($legacy->logs()->count())->toBe(0);
    $this->putJson($url, $payload)->assertRedirect();
    expect($legacy->fresh()->status)->toBe('needs_review')
        ->and($legacy->logs()->where('action', 'resubmitted')->count())->toBe(0);
});
