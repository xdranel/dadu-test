<?php

use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDraft;
use App\Models\Student;
use App\Models\User;
use App\Services\GraduationDraftCleanupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->owner = User::factory()->create();
    $this->student = Student::create(['student_number' => '1202200960', 'name' => 'Expiry Student',
        'academic_year' => 2022, 'study_program' => 'Informatika', 'status' => 'Aktif']);
    $this->period = GraduationPeriod::create(['name' => 'Expiry schedule', 'open_at' => now()->subDays(3),
        'close_at' => now()->subDay(), 'revision_open_at' => now()->subDay(), 'revision_close_at' => now()->addDay(),
        'is_active' => true, 'is_revision_active' => true]);
    $this->draft = fn (array $extra = []) => GraduationRegistrationDraft::create(array_replace([
        'owner_user_id' => $this->owner->id, 'student_number' => $this->student->student_number,
        'graduation_period_id' => $this->period->id], $extra));
    $this->source = fn () => GraduationRegistration::create(['student_number' => $this->student->student_number,
        'student_name' => $this->student->name, 'graduation_period_id' => $this->period->id,
        'graduation_period' => $this->period->name, 'requirements_version' => 2, 'status' => 'needs_review']);
    $this->attach = function ($draft, string $path, $source = null) {
        Storage::disk('local')->put($path, 'pdf');

        return $draft->documents()->create(['document_type' => 'approval_sheet', 'file_name' => 'proof.pdf',
            'file_path' => $path, 'file_type' => 'pdf', 'storage_disk' => 'local', 'source_document_id' => $source?->id]);
    };
});

test('cleanup uses registration deadline for initial drafts and revision deadline for revision drafts', function () {
    $initial = ($this->draft)();
    ($this->attach)($initial, 'expiry/initial.pdf');
    $source = ($this->source)();
    $revision = ($this->draft)(['source_registration_id' => $source->id, 'source_version' => $source->lock_version]);
    ($this->attach)($revision, 'expiry/revision.pdf');
    expect(app(GraduationDraftCleanupService::class)->cleanup())->toBe(1);
    expect($initial->fresh())->toBeNull()->and($revision->fresh())->not->toBeNull();
    Storage::disk('local')->assertMissing('expiry/initial.pdf');
    Storage::disk('local')->assertExists('expiry/revision.pdf');
    $this->period->update(['revision_close_at' => now()->subMinute()]);
    expect(app(GraduationDraftCleanupService::class)->cleanup())->toBe(1);
    expect($revision->fresh())->toBeNull();
    Storage::disk('local')->assertMissing('expiry/revision.pdf');
});

test('cleanup does not expire legacy revision drafts with missing revision dates or drafts at exact deadline', function () {
    $source = ($this->source)();
    $revision = ($this->draft)(['source_registration_id' => $source->id]);
    $this->period->update(['revision_open_at' => null, 'revision_close_at' => null]);
    expect(app(GraduationDraftCleanupService::class)->cleanup())->toBe(0);
    expect($revision->fresh())->not->toBeNull();
    $this->freezeTime();
    $this->period->update(['close_at' => now()]);
    $initial = ($this->draft)();
    expect(app(GraduationDraftCleanupService::class)->cleanup())->toBe(0);
    expect($initial->fresh())->not->toBeNull();
    $this->travelBack();
});

test('cleanup is idempotent and preserves borrowed files final references and final registrations', function () {
    $source = ($this->source)();
    Storage::disk('local')->put('expiry/final.pdf', 'final pdf');
    $document = $source->documents()->create(['document_type' => 'approval_sheet', 'file_name' => 'final.pdf',
        'file_path' => 'expiry/final.pdf', 'file_type' => 'pdf', 'storage_disk' => 'local', 'status' => 'verified']);
    $revision = ($this->draft)(['source_registration_id' => $source->id]);
    ($this->attach)($revision, 'expiry/final.pdf', $document);
    $shared = ($this->draft)();
    ($this->attach)($shared, 'expiry/final.pdf'); // a final reference must protect even an unmarked shared path
    $this->period->update(['revision_close_at' => now()->subMinute()]);
    $cleanup = app(GraduationDraftCleanupService::class);
    expect($cleanup->cleanup())->toBe(2)->and($cleanup->cleanup())->toBe(0);
    expect($source->fresh()->status)->toBe('needs_review')->and($document->fresh()->status)->toBe('verified');
    Storage::disk('local')->assertExists('expiry/final.pdf');
});

test('cleanup rechecks an extended schedule and leaves consumed drafts untouched', function () {
    $active = ($this->draft)();
    $consumed = ($this->draft)(['status' => 'consumed']);
    $stalePeriod = $this->period;
    GraduationPeriod::whereKey($stalePeriod->id)->update(['close_at' => now()->addDay()]);
    expect(app(GraduationDraftCleanupService::class)->cleanup())->toBe(0);
    expect($active->fresh())->not->toBeNull()->and($consumed->fresh())->not->toBeNull();
    $this->period->refresh()->update(['close_at' => now()->subMinute()]);
    expect(app(GraduationDraftCleanupService::class)->cleanup())->toBe(1);
    expect($consumed->fresh())->not->toBeNull();
});

test('cleanup artisan command reports success and may run repeatedly', function () {
    $draft = ($this->draft)();
    $this->artisan('graduation:cleanup-expired-drafts')->assertSuccessful();
    expect($draft->fresh())->toBeNull();
    $this->artisan('graduation:cleanup-expired-drafts')->assertSuccessful();
});

test('cleanup rechecks deadline after selecting candidates under the student lock', function () {
    $draft = ($this->draft)();
    $event = 'eloquent.retrieved: '.Student::class;
    Event::listen($event, function () {
        DB::table('graduation_periods')->where('id', $this->period->id)->update(['close_at' => now()->addDay()]);
    });
    try {
        expect(app(GraduationDraftCleanupService::class)->cleanup())->toBe(0);
        expect($draft->fresh())->not->toBeNull();
    } finally {
        Event::forget($event);
    }
});

test('cleanup defers file deletion until the outer transaction commits and preserves files on rollback', function () {
    $draft = ($this->draft)();
    ($this->attach)($draft, 'expiry/rollback.pdf');
    DB::beginTransaction();
    try {
        expect(app(GraduationDraftCleanupService::class)->cleanup())->toBe(1);
        expect($draft->fresh())->toBeNull();
        Storage::disk('local')->assertExists('expiry/rollback.pdf');
    } finally {
        DB::rollBack();
    }
    expect($draft->fresh())->not->toBeNull();
    Storage::disk('local')->assertExists('expiry/rollback.pdf');
});
