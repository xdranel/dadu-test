<?php

use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use App\Services\GraduationReviewExport;
use App\Services\GraduationReviewQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Rap2hpoutre\FastExcel\FastExcel;
use Spatie\Permission\Models\Permission;
use Tests\Support\YudisiumSidangTaEvidence;

test('review yudisium exposes a semester filter to reviewers', function () {
    $reviewer = User::factory()->create();
    $reviewer->givePermissionTo(Permission::firstOrCreate(['name' => 'graduation_registration_review', 'guard_name' => 'web']));

    $this->actingAs($reviewer)->get(route('admin.graduation-registrations.index'))
        ->assertOk()
        ->assertSee('name="academic_period"', false)
        ->assertSee('name="period_scope"', false);
});

test('review yudisium defaults to running periods and keeps historical rows in filters and exports', function () {
    $reviewer = User::factory()->create();
    $reviewer->givePermissionTo(Permission::firstOrCreate(['name' => 'graduation_registration_review', 'guard_name' => 'web']));
    $previous = AcademicPeriod::create(['year' => '2026/2027', 'semester' => 1, 'label' => 'Semester Ganjil',
        'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => false]);
    $active = AcademicPeriod::create(['year' => '2026/2027', 'semester' => 2, 'label' => 'Semester Genap',
        'start_date' => '2027-01-01', 'end_date' => '2027-06-30', 'is_active' => true]);
    $this->travelTo(now()->setDate(2027, 2, 1));
    $period = fn (string $name, AcademicPeriod $semester, array $overrides = []) => GraduationPeriod::forceCreate($overrides + [
        'name' => $name, 'academic_period_id' => $semester->id, 'open_at' => now()->subDay(),
        'close_at' => now()->addDay(), 'is_active' => true, 'is_revision_active' => false,
    ]);
    $registrationOpen = $period('Pendaftaran genap', $active);
    $verificationOpen = $period('Verifikasi genap', $active, ['is_active' => false, 'is_revision_active' => true,
        'revision_open_at' => now()->subDay(), 'revision_close_at' => now()->addDay()]);
    $closed = $period('Selesai genap', $active, ['close_at' => now()->subHour()]);
    $old = $period('Selesai ganjil', $previous, ['close_at' => now()->subHour()]);
    $register = fn (string $number, ?GraduationPeriod $term, string $status = 'submitted') => GraduationRegistration::forceCreate([
        'student_number' => $number, 'student_name' => 'Peserta '.$number, 'graduation_period_id' => $term?->id,
        'graduation_period' => $term?->name ?? 'Periode dari arsip lama', 'status' => $status,
    ]);
    $opening = $register('001', $registrationOpen);
    $verification = $register('002', $verificationOpen);
    $finished = $register('003', $closed, 'approved');
    $historical = $register('004', $old, 'needs_review');
    $legacy = $register('005', null, 'approved');
    $unlinked = $register('006', $period('Periode tanpa semester', $previous, ['academic_period_id' => null]), 'approved');

    $index = fn (array $filters = []) => $this->get(route('admin.graduation-registrations.index', $filters))->assertOk();
    $ids = fn ($response) => $response->viewData('registrations')->getCollection()->modelKeys();
    $this->actingAs($reviewer);
    $default = $index();
    expect($ids($default))->toBe([$verification->id, $opening->id])
        ->and($default->viewData('counts')['total'])->toBe(2);
    expect($ids($index(['academic_period' => $previous->id])))->toBe([$historical->id]);
    expect($ids($index(['academic_period' => $active->id, 'period' => $closed->id])))->toBe([$finished->id]);
    expect($ids($index(['academic_period' => $active->id, 'period' => 'all', 'period_scope' => 'current'])))
        ->toBe([$finished->id, $verification->id, $opening->id]);
    expect($ids($index(['academic_period' => $active->id, 'period' => $old->id])))->toBe([]);
    expect($ids($index(['period' => 'legacy:Periode dari arsip lama'])))->toBe([$legacy->id]);
    expect($ids($index(['academic_period' => 'unlinked'])))->toBe([$unlinked->id, $legacy->id]);
    expect($ids($index(['period_scope' => 'follow_up'])))->toBe([$historical->id, $verification->id, $opening->id]);

    $export = $this->get(route('admin.graduation-registrations.export'))->assertOk();
    $path = $export->baseResponse->getFile()->getPathname();
    try {
        expect((new FastExcel)->import($path)->pluck('NIM')->all())->toBe([$verification->student_number, $opening->student_number]);
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
    expect((bool) $active->fresh()->is_active)->toBeTrue();
});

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
    expect($row['Sertifikat HKI (Link)'])->toBe(route('graduation-registration-documents.download', $document));
    expect(implode('|', $row))->not->toContain('private-sensitive-location.pdf');
    $response = $export->download(collect([$registration->fresh('documents')]));
    $path = $response->getFile()->getPathname();
    try {
        $first = (new FastExcel)->import($path)->first();
        expect($first['NIM'])->toBe('00123456789')->and($first['No'])->toBe(1);
        $zip = new ZipArchive;
        expect($zip->open($path))->toBeTrue();
        try {
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        } finally {
            $zip->close();
        }
        expect(substr_count($xml, '<f>'))->toBe(1);
        expect($xml)->toContain('HYPERLINK(', route('graduation-registration-documents.download', $document), '=2+2')
            ->not->toContain('<f>=2+2', 'private-sensitive-location.pdf');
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

test('registration export follows the template and includes a protected Sidang TA waiver for the same student', function () {
    Storage::fake('local');
    Lecturer::create(['name' => 'Dosen Wali Contoh', 'lecturer_code' => 'WAL']);
    $student = Student::create(['student_number' => '00123456', 'name' => 'Contoh Yudisium',
        'academic_year' => 2022, 'study_program' => 'Informatika']);
    $waiver = YudisiumSidangTaEvidence::document(YudisiumSidangTaEvidence::registration($student), 'eprt_waiver_letter');
    Storage::disk('local')->put($waiver->file_path, '%PDF-1.4');
    $registration = GraduationRegistration::forceCreate([
        'student_number' => $student->student_number, 'student_name' => $student->name, 'study_program' => 'Informatika',
        'graduation_period' => 'Ganjil 2627 Periode I', 'status' => 'submitted', 'requirements_version' => 2,
        'book_plagiarism_percent' => 25, 'article_plagiarism_percent' => 13.5, 'honors_predicate' => 'summa_cumlaude', 'predicate_criteria' => 'journal',
        'submitted_payload' => ['revision_completion_date' => '2026-12-02', 'article_plagiarism_percent' => 12,
            'diploma_biodata_accurate' => true, 'honors_predicate' => 'summa_cumlaude', 'predicate_criteria' => 'journal',
            'journal_name' => 'Jurnal Uji', 'journal_index' => 'q2'],
        'academic_snapshot' => ['snapshot' => ['academic_advisor_name' => 'Dosen Wali Contoh', 'exam_date' => '01/12/2026',
            'failed_courses' => [], 'retaken_courses' => ['MK-100'], 'payment_status' => 'LUNAS · Dikonfirmasi di Data Akademik'],
            'facts' => ['skpi_approved' => true, 'basila_approved' => false],
            'ta_waiver' => ['public_id' => $waiver->public_id]],
    ]);
    $row = app(GraduationReviewExport::class)->row($registration);
    expect(array_keys($row))->toBe([
        'No', 'Periode Yudisium', 'NIM', 'Nama Mahasiswa', 'Program Studi', 'Dosen Wali', 'Judul TA',
        'Pembimbing 1', 'Pembimbing 2', 'Penguji 1', 'Penguji 2', 'Tanggal Sidang', 'Tanggal Selesai Revisi',
        'Plagiasi Buku TA (%)', 'Plagiasi Artikel (%)', 'Apakah biodata dummy ijazah sudah sesuai?',
        'Semester', 'IPK', 'SKS Lulus', 'TAK', 'EPRT', 'Surat Pemakluman EPRT (Link)', 'Nilai TA',
        'MK Belum Lulus', 'MK Mengulang', 'Status BPP', 'Status SKPI', 'Status Foto BASILA',
        'Status Sidang Tingkat 3', 'Status Bayar Wisuda', 'Mengajukan Predikat Tambahan?', 'Kriteria Prestasi',
        'Nama jurnal / konferensi', 'Indeks Jurnal', 'Capaian Prestasi Lomba', 'Nama Penyelenggara Lomba',
        'Bukti Validasi Unit Riset & Kerjasama (Link)', 'Sertifikat HKI (Link)', 'Surat implementasi di mitra (Link)',
        'BA verifikasi lomba dari unit KKA (Link)', 'Sertifikat lomba (Link)', 'Nama konferensi/jurnal',
        'Bukti indeksasi Scopus jurnal (Link)', 'LoA jurnal (Link)', 'Form validasi publikasi dari unit riset dan kerja sama (Link)',
        'Pernyataan menyelesaikan publikasi jurnal (Link)', 'Review / revisi jurnal (Link)', 'Artikel jurnal yang sudah terbit (Link)',
        'Bukti indeksasi Scopus konferensi (Link)', 'LoA konferensi (Link)', 'Revisi dari reviewer konferensi (Link)',
        'Pernyataan menyelesaikan publikasi konferensi (Link)', 'Sertifikat / bukti presentasi konferensi (Link)',
    ]);
    expect($row)->toMatchArray([
        'Dosen Wali' => 'WAL', 'Tanggal Sidang' => '01/12/2026', 'Tanggal Selesai Revisi' => '02/12/2026',
        'Plagiasi Buku TA (%)' => '25', 'Plagiasi Artikel (%)' => '13.5', 'Apakah biodata dummy ijazah sudah sesuai?' => 'Ya',
        'MK Belum Lulus' => '[]', 'MK Mengulang' => '["MK-100"]', 'Status SKPI' => 'Y',
        'Status Foto BASILA' => 'N', 'Status Bayar Wisuda' => 'LUNAS', 'Mengajukan Predikat Tambahan?' => 'Summa-Cumlaude',
        'Nama jurnal / konferensi' => 'Jurnal Uji', 'Nama konferensi/jurnal' => 'Jurnal Uji', 'Indeks Jurnal' => 'Q2',
        'Sertifikat HKI (Link)' => '', 'Surat Pemakluman EPRT (Link)' => route('graduation-ta-waivers.preview', $waiver->public_id),
    ]);

    $other = $registration->replicate();
    $other->student_number = '00123457';
    expect(app(GraduationReviewExport::class)->row($other)['Surat Pemakluman EPRT (Link)'])->toBe('-');
});
