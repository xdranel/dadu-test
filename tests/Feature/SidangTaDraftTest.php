<?php

use App\Models\AcademicPeriod;
use App\Models\SidangTaPeriod;
use App\Models\SidangTaRegistration;
use App\Models\SidangTaRegistrationDraft;
use App\Models\Student;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->studentUser = User::factory()->create([
        'username' => '1202200001', 'email' => 'draft-test@mahasiswa.test',
        'status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false,
    ]);
    Student::create([
        'student_number' => '1202200001', 'name' => 'Draft Student',
        'email' => $this->studentUser->email, 'academic_year' => 2022,
        'study_program' => 'Informatika', 'status' => 'Aktif',
    ]);
    foreach (['create', 'read'] as $action) {
        $permission = Permission::firstOrCreate([
            'name' => "sidang_ta_registration_{$action}", 'guard_name' => 'web',
        ]);
        $this->studentUser->givePermissionTo($permission);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->period = SidangTaPeriod::create([
        'name' => 'Periode C2', 'is_active' => true,
        'open_at' => now()->subDay(), 'close_at' => now()->addDay(),
    ]);
    $this->data = [
        'sidang_ta_period_id' => $this->period->id,
        'student_phone' => '081234567890', 'parent_phone' => '081234567891',
    ];
});

test('starts_and_resumes_saved_stage_one_without_final_submission', function () {
    $before = SidangTaRegistration::count();
    $response = $this->actingAs($this->studentUser)
        ->postJson(route('sidang-ta-drafts.store'), $this->data)->assertCreated();
    $id = $response->json('data.id');

    $this->getJson(route('sidang-ta-drafts.edit', $id))->assertOk()
        ->assertJsonPath('data.payload.student_phone', '081234567890')
        ->assertJsonPath('data.sidang_ta_period_id', $this->period->id)
        ->assertJsonPath('data.version', 1);
    expect(SidangTaRegistration::count())->toBe($before);
    expect(SidangTaRegistrationDraft::findOrFail($id)->owner_user_id)
        ->toBe($this->studentUser->id);
});

test('approved TA participants cannot bypass the registration closure with saved drafts or direct posts', function (?string $resultStatus, string $notice) {
    $this->actingAs($this->studentUser);
    $oldSemester = AcademicPeriod::create(['year' => '2025/2026', 'semester' => 2, 'label' => 'Semester lama',
        'start_date' => '2026-02-01', 'end_date' => '2026-07-31']);
    $activeSemester = AcademicPeriod::create(['year' => '2026/2027', 'semester' => 1, 'label' => 'Semester aktif',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true]);
    $this->period->update(['academic_period_id' => $activeSemester->id]);
    $old = SidangTaPeriod::create(['name' => 'Sidang terdahulu', 'academic_period_id' => $oldSemester->id,
        'open_at' => now()->subDays(15), 'close_at' => now()->subDays(10)]);
    $registration = SidangTaRegistration::create(['sidang_ta_period_id' => $old->id,
        'student_number' => $this->studentUser->username, 'student_name' => 'Draft Student', 'status' => 'approved',
        'academic_snapshot' => ['admission' => ['eprt' => ['mode' => 'automatic']]],
        'student_phone' => $this->data['student_phone'], 'parent_phone' => $this->data['parent_phone'],
        'graduation_payment_date' => today()->subDays(14), 'diploma_biodata_accurate' => true]);
    $result = $registration->roomSchedule()->create(['student_number' => $registration->student_number,
        'state' => 'completed', 'was_confirmed' => true, 'result_status' => 'failed']);
    $this->get(route('sidang-ta-registrations.index'))->assertOk()->assertSee('Mulai Pendaftaran');
    $id = $this->postJson(route('sidang-ta-drafts.store'), $this->data)->assertCreated()->json('data.id');

    if ($resultStatus === null) {
        $result->delete();
    } else {
        $result->update(['result_status' => $resultStatus]);
    }
    $this->get(route('sidang-ta-registrations.index'))->assertOk()
        ->assertDontSee($notice)->assertSee('Disetujui')->assertDontSee('Mulai Pendaftaran')->assertDontSee('Draft tersimpan');
    $this->get(route('sidang-ta-registrations.create'))->assertRedirect(route('sidang-ta-registrations.index'));
    $this->postJson(route('sidang-ta-drafts.store'), $this->data)->assertUnprocessable()
        ->assertJsonPath('errors.draft.0', $notice);
    $this->getJson(route('sidang-ta-drafts.edit', $id))->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->postJson(route('sidang-ta-drafts.steps.store', [$id, 1]), $this->data + ['version' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->postJson(route('sidang-ta-drafts.review', $id), ['version' => 1])->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->getJson(route('sidang-ta-drafts.preview', $id))->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->postJson(route('sidang-ta-registrations.store'), ['draft_id' => $id, 'version' => 1, 'action' => 'submit', 'declaration_accepted' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->get(route('sidang-ta-registrations.show', $registration))->assertOk();
    expect(SidangTaRegistration::count())->toBe(1);
    expect(SidangTaRegistrationDraft::findOrFail($id)->status)->toBe('active');
})->with([
    'approved and waiting for a schedule' => [null, 'Pengajuan Sidang TA Anda sudah disetujui.'],
    'approved and waiting for a result' => ['pending', 'Pengajuan Sidang TA Anda sudah disetujui.'],
    'passed' => ['passed', 'Anda sudah dinyatakan lulus Sidang TA. Riwayat pengajuan tetap dapat dilihat.'],
]);

test('retry_start_returns_same_draft_without_overwriting', function () {
    $first = $this->actingAs($this->studentUser)
        ->postJson(route('sidang-ta-drafts.store'), $this->data)->assertCreated();
    $second = $this->postJson(route('sidang-ta-drafts.store'), array_replace($this->data, [
        'student_phone' => '080000000000',
    ]))->assertCreated();

    expect($second->json('data.id'))->toBe($first->json('data.id'));
    $second->assertJsonPath('data.payload.student_phone', '081234567890');
    expect(SidangTaRegistrationDraft::where('owner_user_id', $this->studentUser->id)->count())->toBe(1);
});

test('rejects_closed_period_and_incomplete_contacts', function () {
    $this->period->update(['close_at' => now()->subHour()]);
    $this->actingAs($this->studentUser)
        ->postJson(route('sidang-ta-drafts.store'), $this->data)
        ->assertUnprocessable()->assertJsonValidationErrors('sidang_ta_period_id');
    $this->postJson(route('sidang-ta-drafts.store'), [])
        ->assertUnprocessable()->assertJsonValidationErrors(['student_phone', 'parent_phone']);
    expect(SidangTaRegistrationDraft::count())->toBe(0);
});

test('rejects_client_supplied_internal_metadata', function () {
    $this->actingAs($this->studentUser)
        ->postJson(route('sidang-ta-drafts.store'), array_replace($this->data, [
            'owner_user_id' => 999, 'student_number' => '999', 'status' => 'consumed',
        ]))->assertUnprocessable()
        ->assertJsonValidationErrors(['owner_user_id', 'student_number', 'status']);
    expect(SidangTaRegistrationDraft::count())->toBe(0);
});

test('saves_contacts_and_rejects_stale_version', function () {
    $id = $this->actingAs($this->studentUser)
        ->postJson(route('sidang-ta-drafts.store'), $this->data)->assertCreated()->json('data.id');
    $url = route('sidang-ta-drafts.steps.store', ['draft' => $id, 'step' => 1]);
    $data = array_replace($this->data, ['version' => 1, 'student_phone' => '089999999999']);
    SidangTaRegistrationDraft::whereKey($id)->update(['reviewed_version' => 1]);

    $this->postJson($url, $data)->assertOk()->assertJsonPath('data.version', 2);
    $this->postJson($url, array_replace($data, ['student_phone' => '080000000000']))
        ->assertStatus(409);
    $draft = SidangTaRegistrationDraft::findOrFail($id);
    expect($draft->payload['student_phone'])->toBe('089999999999');
    expect($draft->reviewed_version)->toBeNull();
});

test('other_user_cannot_read_or_save_draft_even_with_permissions', function () {
    $id = $this->actingAs($this->studentUser)
        ->postJson(route('sidang-ta-drafts.store'), $this->data)->assertCreated()->json('data.id');
    $other = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $other->givePermissionTo(['sidang_ta_registration_read', 'sidang_ta_registration_create']);

    $this->actingAs($other)->getJson(route('sidang-ta-drafts.edit', $id))->assertForbidden();
    $this->postJson(route('sidang-ta-drafts.steps.store', ['draft' => $id, 'step' => 1]),
        array_replace($this->data, ['version' => 1]))->assertForbidden();
});

test('cannot_skip_required_previous_stages', function () {
    $id = $this->actingAs($this->studentUser)
        ->postJson(route('sidang-ta-drafts.store'), $this->data)->assertCreated()->json('data.id');
    $this->postJson(route('sidang-ta-drafts.steps.store', ['draft' => $id, 'step' => 4]), [
        'version' => 1, 'diploma_biodata_accurate' => false,
        'documents' => ['pdm_submission_proof' => \Illuminate\Http\UploadedFile::fake()
            ->create('pdm.pdf', 100, 'application/pdf')],
    ])->assertStatus(409);
    expect(SidangTaRegistrationDraft::findOrFail($id)->version)->toBe(1);
});

test('unlinked_user_cannot_start_draft', function () {
    $other = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $other->givePermissionTo('sidang_ta_registration_create');
    $this->actingAs($other)->postJson(route('sidang-ta-drafts.store'), $this->data)
        ->assertUnprocessable()->assertJsonValidationErrors('student');
});

test('rejects_source_registration_id_on_new_draft_request', function () {
    $this->actingAs($this->studentUser)
        ->postJson(route('sidang-ta-drafts.store'), array_replace($this->data, [
            'source_registration_id' => 123,
        ]))->assertUnprocessable()->assertJsonValidationErrors('source_registration_id');
    expect(SidangTaRegistrationDraft::count())->toBe(0);
});

test('read_only_owner_cannot_start_or_save_draft', function () {
    $id = $this->actingAs($this->studentUser)
        ->postJson(route('sidang-ta-drafts.store'), $this->data)->assertCreated()->json('data.id');
    $this->studentUser->revokePermissionTo('sidang_ta_registration_create');
    $this->studentUser->unsetRelation('permissions');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($this->studentUser)
        ->postJson(route('sidang-ta-drafts.store'), $this->data)->assertForbidden();
    $this->postJson(route('sidang-ta-drafts.steps.store', ['draft' => $id, 'step' => 1]),
        array_replace($this->data, ['version' => 1]))->assertForbidden();
    expect(SidangTaRegistrationDraft::findOrFail($id)->version)->toBe(1);
});

test('an approved TA blocks edits and resubmission of another registration already in revision', function () {
    $this->studentUser->givePermissionTo(Permission::findOrCreate('sidang_ta_registration_update', 'web'));
    $attributes = [
        'sidang_ta_period_id' => $this->period->id,
        'student_number' => $this->studentUser->username, 'student_name' => 'Draft Student',
        'academic_snapshot' => ['admission' => ['eprt' => ['mode' => 'automatic']]],
        'student_phone' => $this->data['student_phone'], 'parent_phone' => $this->data['parent_phone'],
        'graduation_payment_date' => today(), 'diploma_biodata_accurate' => true,
    ];
    $source = SidangTaRegistration::create($attributes + ['status' => 'needs_review'])->fresh();
    $draft = SidangTaRegistrationDraft::create([
        'owner_user_id' => $this->studentUser->id, 'student_number' => $source->student_number,
        'sidang_ta_period_id' => $this->period->id, 'source_registration_id' => $source->id,
        'source_version' => $source->lock_version, 'version' => 1, 'reviewed_version' => 1,
    ]);
    $past = SidangTaPeriod::create(['name' => 'Periode sebelumnya', 'open_at' => now()->subDays(10), 'close_at' => now()->subDays(5)]);
    SidangTaRegistration::create(array_replace($attributes, ['sidang_ta_period_id' => $past->id, 'status' => 'approved']));
    $receipt = route('sidang-ta-registrations.show', $source);

    $this->actingAs($this->studentUser)->get(route('sidang-ta-registrations.index'))->assertOk()
        ->assertDontSee('Detail Revisi')->assertDontSee('Lanjutkan draft');
    $this->get(route('sidang-ta-registrations.edit', $source))->assertRedirect($receipt);
    $this->get($receipt)->assertOk()->assertDontSee('Perbaiki Pengajuan');
    $this->postJson(route('sidang-ta-drafts.revision', $source))->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->getJson(route('sidang-ta-drafts.edit', $draft))->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->getJson(route('sidang-ta-drafts.preview', $draft))->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->postJson(route('sidang-ta-drafts.steps.store', [$draft, 1]), $this->data + ['version' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->postJson(route('sidang-ta-drafts.review', $draft), ['version' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->putJson(route('sidang-ta-registrations.update', $source), [
        'draft_id' => $draft->id, 'version' => 1, 'action' => 'submit', 'declaration_accepted' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('draft');

    expect(SidangTaRegistration::count())->toBe(2)->and($source->fresh()->status)->toBe('needs_review')
        ->and($source->logs()->count())->toBe(0)->and($draft->fresh()->status)->toBe('active');
});

test('an inactive academic semester blocks new TA drafts and old direct draft links until reactivation', function () {
    $semester = \App\Models\AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $this->period->update(['academic_period_id' => $semester->id]);
    $id = $this->actingAs($this->studentUser)->postJson(route('sidang-ta-drafts.store'), $this->data)->assertCreated()->json('data.id');

    $semester->update(['is_active' => false]);
    $this->get(route('sidang-ta-registrations.index'))->assertOk()->assertDontSee('Mulai Pendaftaran')->assertDontSee('Lanjutkan draft');
    $this->getJson(route('sidang-ta-drafts.edit', $id))->assertUnprocessable()->assertJsonValidationErrors('draft');
    $this->postJson(route('sidang-ta-drafts.store'), $this->data)->assertUnprocessable();
    $semester->update(['is_active' => true]);
    $this->getJson(route('sidang-ta-drafts.edit', $id))->assertOk();
});

test('TA execution failure allows a later registration period within the same academic semester', function () {
    $this->actingAs($this->studentUser);
    $semester = AcademicPeriod::create(['year' => '2026/2027', 'semester' => 1, 'label' => 'Semester pertama',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true]);
    $this->period->update(['academic_period_id' => $semester->id]);
    $next = SidangTaPeriod::create(['name' => 'Pendaftaran berikutnya', 'academic_period_id' => $semester->id,
        'open_at' => now()->subHour(), 'close_at' => now()->addDay(), 'is_active' => true]);
    $registration = SidangTaRegistration::create([
        'sidang_ta_period_id' => $this->period->id, 'student_number' => $this->studentUser->username,
        'student_name' => 'Draft Student', 'status' => 'approved', 'requirements_version' => 2,
        'academic_snapshot' => ['admission' => ['eprt' => ['mode' => 'automatic']]],
        'student_phone' => '081234567890', 'parent_phone' => '081234567891',
        'graduation_payment_date' => today(), 'diploma_biodata_accurate' => true,
    ]);
    $registration->roomSchedule()->create(['student_number' => $registration->student_number,
        'state' => 'completed', 'was_confirmed' => true, 'result_status' => 'failed']);
    $this->get(route('sidang-ta-registrations.index'))->assertOk()->assertSee('data-registration-start', false);
    $this->postJson(route('sidang-ta-drafts.store'), $this->data)
        ->assertUnprocessable()->assertJsonValidationErrors('sidang_ta_period_id');
    $this->postJson(route('sidang-ta-drafts.store'), array_replace($this->data, ['sidang_ta_period_id' => $next->id]))->assertCreated();
});

test('a rejected TA registration can be retried only in a later registration period', function () {
    $this->actingAs($this->studentUser);
    $draft = $this->postJson(route('sidang-ta-drafts.store'), $this->data)->assertCreated()->json('data.id');
    SidangTaRegistration::create([
        'sidang_ta_period_id' => $this->period->id, 'student_number' => $this->studentUser->username,
        'student_name' => 'Draft Student', 'status' => 'rejected', 'requirements_version' => 2,
        'student_phone' => '081234567890', 'parent_phone' => '081234567891',
        'graduation_payment_date' => today(), 'diploma_biodata_accurate' => true,
    ]);
    $this->postJson(route('sidang-ta-drafts.store'), $this->data)->assertUnprocessable()->assertJsonValidationErrors('sidang_ta_period_id');
    $this->getJson(route('sidang-ta-drafts.edit', $draft))->assertUnprocessable()->assertJsonValidationErrors('sidang_ta_period_id');
    $this->deleteJson(route('sidang-ta-drafts.destroy', $draft), ['version' => 1])->assertSuccessful();
    $later = SidangTaPeriod::create(['name' => 'Pendaftaran berikutnya',
        'open_at' => now()->subHour(), 'close_at' => now()->addDay(), 'is_active' => true]);
    $this->postJson(route('sidang-ta-drafts.store'), array_replace($this->data, ['sidang_ta_period_id' => $later->id]))->assertCreated();
});

test('multiple rejected TA registrations still allow a later open period in the same semester', function () {
    $this->actingAs($this->studentUser);
    $semester = AcademicPeriod::create(['year' => '2026/2027', 'semester' => 1, 'label' => 'Semester aktif',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true]);
    $this->period->update(['academic_period_id' => $semester->id]);
    $rejectedPeriod = SidangTaPeriod::create(['name' => 'Periode sebelumnya', 'academic_period_id' => $semester->id,
        'open_at' => now()->subDays(2), 'close_at' => now()->addDay(), 'is_active' => true]);
    $third = SidangTaPeriod::create(['name' => 'Periode ketiga', 'academic_period_id' => $semester->id,
        'open_at' => now()->subHour(), 'close_at' => now()->addDay(), 'is_active' => true]);
    foreach ([$rejectedPeriod, $this->period] as $period) {
        SidangTaRegistration::create([
            'sidang_ta_period_id' => $period->id, 'student_number' => $this->studentUser->username,
            'student_name' => 'Draft Student', 'status' => 'rejected',
            'student_phone' => '081234567890', 'parent_phone' => '081234567891',
            'graduation_payment_date' => today(), 'diploma_biodata_accurate' => true,
        ]);
    }
    $this->postJson(route('sidang-ta-drafts.store'), array_replace($this->data, ['sidang_ta_period_id' => $third->id]))
        ->assertCreated();
});
