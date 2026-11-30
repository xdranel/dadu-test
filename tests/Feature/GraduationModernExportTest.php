<?php

use App\Models\GraduationRegistration;
use App\Models\User;
use App\Services\GraduationReviewExport;
use App\Services\GraduationReviewQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Rap2hpoutre\FastExcel\FastExcel;
use Spatie\Permission\Models\Permission;

test('modern listing and export share all matching rows beyond the current page', function () {
    Permission::firstOrCreate(['name' => 'graduation_registration_review', 'guard_name' => 'web']);
    $reviewer = User::factory()->create();
    $reviewer->givePermissionTo('graduation_registration_review');
    foreach (range(1, 20) as $i) {
        GraduationRegistration::forceCreate(['student_number' => '130120'.str_pad($i, 4, '0', STR_PAD_LEFT),
            'student_name' => 'Export target '.$i, 'graduation_period' => 'Legacy', 'study_program' => 'Informatika',
            'status' => 'submitted', 'honors_predicate' => 'cumlaude', 'predicate_criteria' => 'hki']);
    }
    GraduationRegistration::forceCreate(['student_number' => '1301209999', 'student_name' => 'Other',
        'graduation_period' => 'Legacy', 'status' => 'approved', 'honors_predicate' => 'none']);
    $filters = ['search' => 'Export target', 'honors' => 'yes', 'criteria' => 'hki', 'study_program' => 'Informatika', 'status' => 'submitted'];
    $response = $this->actingAs($reviewer)->get(route('admin.graduation-registrations.index', $filters + ['page' => 2]))->assertOk();
    expect($response->viewData('counts')['total'])->toBe(20);
    $response = $this->get(route('admin.graduation-registrations.export', $filters + ['page' => 2]))->assertOk();
    $path = $response->baseResponse->getFile()->getPathname();
    try {
        expect((new FastExcel)->import($path))->toHaveCount(20);
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

test('modern query shares honors criteria search status and prodi filters including legacy publication', function () {
    foreach ([['journal', 'cumlaude'], ['publikasi', 'cumlaude'], ['conference', 'cumlaude'], ['journal', 'none']] as $i => [$criteria, $honors]) {
        GraduationRegistration::forceCreate(['student_number' => '13012000'.$i, 'student_name' => 'Target '.$i,
            'study_program' => 'Informatika', 'graduation_period' => 'Legacy', 'status' => 'submitted',
            'honors_predicate' => $honors, 'predicate_criteria' => $criteria]);
    }
    $service = app(GraduationReviewQuery::class);
    $filters = $service->filters(Request::create('/', 'GET', ['search' => 'Target', 'status' => 'submitted',
        'study_program' => 'Informatika', 'honors' => 'yes', 'criteria' => 'journal', 'page' => 2]));
    expect($filters)->not->toHaveKey('page');
    expect($service->query($filters)->count())->toBe(2);
    expect($service->counts($filters)['total'])->toBe(2);
});

test('modern real xlsx escapes formulas includes protected criterion URLs and omits private paths', function () {
    Storage::fake('local');
    $registration = GraduationRegistration::forceCreate(['student_number' => '00123456789', 'student_name' => '=2+2',
        'graduation_period' => 'Modern', 'status' => 'submitted', 'requirements_version' => 2, 'lock_version' => 0,
        'honors_predicate' => 'cumlaude', 'predicate_criteria' => 'hki',
        'submitted_payload' => ['honors_predicate' => 'cumlaude', 'predicate_criteria' => 'hki'],
        'academic_snapshot' => ['snapshot' => ['gpa' => 3.5], 'eprt' => ['mode' => 'automatic']]]);
    $document = $registration->documents()->forceCreate(['document_type' => 'hki_certificate', 'file_name' => 'hki.pdf',
        'file_path' => 'private-sensitive-location.pdf', 'file_type' => 'pdf', 'file_size' => 9,
        'storage_disk' => 'local', 'status' => 'verified']);
    Storage::disk('local')->put($document->file_path, '%PDF-test');
    $export = app(GraduationReviewExport::class);
    $row = $export->row($registration->fresh('documents'));
    expect(implode('|', array_map('strval', array_values($row))))
        ->toContain(route('graduation-registration-documents.download', $document))
        ->not->toContain('private-sensitive-location.pdf');
    $response = $export->download(collect([$registration->fresh('documents')]));
    $path = $response->getFile()->getPathname();
    try {
        expect((new FastExcel)->import($path)->first()['NIM'])->toBe('00123456789');
        $zip = new ZipArchive;
        expect($zip->open($path))->toBeTrue();
        try {
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        } finally {
            $zip->close();
        }
        expect($xml)->not->toMatch('/<f[ >]/')->toContain('=2+2');
        expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');
        expect($response->shouldDeleteFileAfterSend())->toBeTrue();
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

test('modern export reads original academic advisor and examiner keys from the complete admission snapshot', function () {
    $registration = new GraduationRegistration;
    $registration->forceFill(['id' => 77, 'requirements_version' => 2, 'student_number' => '00077',
        'student_name' => 'Snapshot only', 'status' => 'submitted', 'submitted_payload' => ['honors_predicate' => 'none'],
        'academic_snapshot' => ['snapshot' => ['advisor_1' => 'Pembimbing historis', 'examiner_1' => 'Penguji historis']]]);
    $registration->setRelation('documents', collect());
    $row = app(GraduationReviewExport::class)->row($registration);
    expect($row['Pembimbing 1'])->toBe('Pembimbing historis')->and($row['Penguji 1'])->toBe('Penguji historis');
});
