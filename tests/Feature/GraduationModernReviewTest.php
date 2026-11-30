<?php

use App\Models\GraduationRegistration;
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
    Student::create(['student_number' => '1301200001', 'name' => 'Review Modern',
        'academic_year' => 2022, 'study_program' => 'Informatika', 'email' => 'review-modern@test.local']);
    $this->registration = GraduationRegistration::forceCreate([
        'student_number' => '1301200001', 'student_name' => 'Review Modern', 'study_program' => 'Informatika',
        'graduation_period' => 'Modern', 'status' => 'submitted', 'requirements_version' => 2, 'lock_version' => 0,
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

test('modern document rejection leaves overall status unchanged until explicit decision', function () {
    $document = ($this->attach)('approval_sheet');
    $service = app(GraduationReviewService::class);
    $result = $service->markDocument($this->reviewer, $document, ['version' => 0, 'status' => 'rejected', 'notes' => 'Tanda tangan belum lengkap']);
    expect($result->status)->toBe('submitted')->and($result->lock_version)->toBe(1);
    expect($document->fresh()->status)->toBe('rejected');
    $result = $service->decide($this->reviewer, $result, ['version' => 1, 'status' => 'needs_review', 'review_notes' => 'Perbaiki pengesahan']);
    expect($result->status)->toBe('needs_review')->and($result->lock_version)->toBe(2);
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
    expect($service->decide($this->reviewer, $this->registration, ['version' => 0, 'status' => 'approved',
        'is_free_of_sanction' => true, 'cumlaude_verified_by_admin' => true])->status)->toBe('approved');
});

test('modern admin detail presents source payload snapshot correction form and complete audit', function () {
    $this->registration->logs()->create(['action' => 'submitted', 'from_status' => null, 'to_status' => 'submitted',
        'performed_by' => $this->reviewer->id, 'performed_at' => now(), 'notes' => 'Jejak pengiriman awal',
        'metadata' => ['key' => 'Metadata audit internal']]);
    $this->actingAs($this->reviewer)->get(route('admin.graduation-registrations.show', $this->registration))
        ->assertOk()->assertSee('Plagiasi artikel')->assertSee('Nilai awal mahasiswa')
        ->assertSee('Snapshot akademik')->assertSee('Jejak pengiriman awal')
        ->assertSee('data-yudisium-summary', false)->assertSee('Ringkasan Pengajuan')
        ->assertSee('data-document-preview-modal', false)->assertSee('Metadata audit internal')
        ->assertSee('name="version"', false)->assertSee('name="reason"', false);
});
