<?php

use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDraft;
use App\Models\Student;
use App\Models\User;
use App\Services\GraduationRevisionExpiryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->student = Student::create(['student_number' => '1202200965', 'name' => 'Revision Expiry',
        'academic_year' => 2022, 'study_program' => 'Informatika', 'status' => 'Aktif']);
    $this->period = GraduationPeriod::create(['name' => 'Expired verification', 'open_at' => now()->subDays(5),
        'close_at' => now()->subDays(3), 'revision_open_at' => now()->subDays(2), 'revision_close_at' => now()->subDay(),
        'is_active' => false, 'is_revision_active' => false]);
    $this->registration = fn (array $extra = []) => GraduationRegistration::create(array_replace([
        'student_number' => $this->student->student_number, 'student_name' => $this->student->name,
        'graduation_period_id' => $this->period->id, 'graduation_period' => $this->period->name,
        'requirements_version' => 2, 'status' => 'needs_review', 'lock_version' => 4], $extra));
});

test('expired yudisium revisions are rejected once with audit reason and version increment', function () {
    $registration = ($this->registration)();
    $registration->logAction('revision_requested', 'submitted', 'needs_review', 'Please correct');
    $service = app(GraduationRevisionExpiryService::class);
    expect($service->run())->toBe(1)->and($service->run())->toBe(0);
    $registration->refresh();
    expect($registration->status)->toBe('rejected')->and($registration->lock_version)->toBe(5)
        ->and($registration->review_notes)->toBe(GraduationRevisionExpiryService::NOTE)
        ->and($registration->reviewed_by)->toBeNull()->and($registration->reviewed_at)->not->toBeNull();
    expect($registration->logs()->count())->toBe(2);
    $log = $registration->logs()->where('action', 'rejected')->firstOrFail();
    expect($log->notes)->toBe(GraduationRevisionExpiryService::NOTE)->and($log->performed_by)->toBeNull();
});

test('revision expiry excludes legacy and submitted approved rejected or unconfigured applications', function () {
    foreach ([['requirements_version' => 1], ['status' => 'submitted'], ['status' => 'approved'], ['status' => 'rejected']] as $extra) {
        ($this->registration)($extra);
    }
    expect(app(GraduationRevisionExpiryService::class)->run())->toBe(0);
    $waiting = ($this->registration)();
    $this->period->update(['revision_open_at' => null]);
    expect(app(GraduationRevisionExpiryService::class)->run())->toBe(0);
    expect($waiting->fresh()->status)->toBe('needs_review');
});

test('revision expiry preserves exact deadline and disabled future schedule', function () {
    $this->freezeTime();
    $registration = ($this->registration)();
    $this->period->update(['revision_close_at' => now()]);
    expect(app(GraduationRevisionExpiryService::class)->run())->toBe(0);
    $this->period->update(['revision_close_at' => now()->addDay()]);
    expect(app(GraduationRevisionExpiryService::class)->run())->toBe(0);
    expect($registration->fresh()->status)->toBe('needs_review');
    $this->travelBack();
});

test('scheduled cleanup removes expired revision draft and rejects source while preserving final documents', function () {
    $registration = ($this->registration)();
    Storage::disk('local')->put('revision/final.pdf', 'final');
    $document = $registration->documents()->create(['document_type' => 'approval_sheet', 'file_name' => 'final.pdf',
        'file_path' => 'revision/final.pdf', 'file_type' => 'pdf', 'storage_disk' => 'local', 'status' => 'verified']);
    $owner = User::factory()->create();
    $draft = GraduationRegistrationDraft::create(['owner_user_id' => $owner->id,
        'student_number' => $this->student->student_number, 'graduation_period_id' => $this->period->id,
        'source_registration_id' => $registration->id, 'source_version' => 4]);
    $draft->documents()->create(['document_type' => 'approval_sheet', 'file_name' => 'final.pdf',
        'file_path' => 'revision/final.pdf', 'file_type' => 'pdf', 'storage_disk' => 'local', 'source_document_id' => $document->id]);
    $this->artisan('graduation:cleanup-expired-drafts')->assertSuccessful();
    expect($draft->fresh())->toBeNull()->and($registration->fresh()->status)->toBe('rejected');
    expect($document->fresh()->status)->toBe('verified');
    Storage::disk('local')->assertExists('revision/final.pdf');
});

test('revision expiry rechecks changed deadline after selection and does not reject a resubmission', function () {
    $registration = ($this->registration)();
    $event = 'eloquent.retrieved: '.Student::class;
    Event::listen($event, function () {
        DB::table('graduation_periods')->where('id', $this->period->id)->update(['revision_close_at' => now()->addDay()]);
    });
    try {
        expect(app(GraduationRevisionExpiryService::class)->run())->toBe(0);
        expect($registration->fresh()->status)->toBe('needs_review');
    } finally {
        Event::forget($event);
    }
    $this->period->refresh()->update(['revision_close_at' => now()->subDay()]);
    Event::listen($event, function () use ($registration) {
        DB::table('graduation_registrations')->where('id', $registration->id)->update(['status' => 'submitted']);
    });
    try {
        expect(app(GraduationRevisionExpiryService::class)->run())->toBe(0);
        expect($registration->fresh()->status)->toBe('submitted');
    } finally {
        Event::forget($event);
    }
});
