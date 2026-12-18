<?php

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Student;
use App\Models\StudentCourse;
use App\Models\User;
use App\Support\ExamPlottingOptions;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Role;

it('previews RAW Master on the selected KRS term without interpreting UNIK or changing the calendar', function () {
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil', 'start_date' => '2026-08-01',
        'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $other = AcademicPeriod::create([
        'year' => '2025/2026', 'semester' => 2, 'label' => 'Genap', 'start_date' => '2026-02-01',
        'end_date' => '2026-07-31', 'is_active' => false,
    ]);
    $period = ExamPeriod::create([
        'academic_period_id' => $semester->id, 'type' => 'uts',
        'plotting_starts_at' => '2026-09-01 08:00', 'plotting_ends_at' => '2026-09-29 17:00',
        'exam_starts_at' => '2026-10-01 08:00', 'exam_ends_at' => '2026-10-06 17:00',
    ]);

    foreach ([['0121', 'A', $semester], ['0120', 'A', $semester], ['0111', 'B', $semester], ['0222', 'A', $other]] as [$nim, $class, $term]) {
        Student::create([
            'student_number' => $nim, 'name' => 'Mahasiswa Uji', 'academic_year' => 2024,
            'active_semester' => 4, 'study_program' => 'Informatika', 'status' => 'Aktif',
        ]);
        StudentCourse::create([
            'student_number' => $nim, 'course_code' => 'EX101', 'course_name' => 'Mata Kuliah Uji',
            'course_class' => $class, 'academic_year' => $term->year, 'semester' => 4, 'academic_period_id' => $term->id,
        ]);
    }

    $actor = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $actor->assignRole(Role::findOrCreate('admin'));
    $otherActor = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $otherActor->assignRole(Role::findOrCreate('Pelaksana'));
    $path = tempnam(sys_get_temp_dir(), 'exam_preview_');
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->getCurrentSheet()->setName('PETUNJUK');
    $writer->addRow(Row::fromValues(['Contoh lembar di luar DATA MASTER']));
    $writer->addNewSheetAndMakeItCurrent()->setName('DATA MASTER');
    $writer->addRow(Row::fromValues([
        'Kelas', 'Unik', 'Kode MK', 'Metode Pelaksanaan (WAJIB DIISI)', 'Pembagian Peserta Ujian (WAJIB DIISI)',
        'Jadwal Ujian Fix', 'Waktu Mulai', 'Waktu Selesai', 'Ruang Ujian 1 (NIM Ganjil)', 'Ruang Ujian 2 (NIM Genap)',
    ]));
    $row = Row::fromValues([
        'A', null, 'EX101', 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)', 'DIBAGI 2 (JIKA PESERTA KELAS > 30)',
        '02/10/2026', '08.00', '09:30', 'KTT1.07', null,
    ]);
    $cells = $row->getCells();
    $cells[1] = new FormulaCell('="CATATAN_INTERNAL_UNIK"', null);
    $cells[9] = new FormulaCell('="KTT1.08"', null);
    $writer->addRow(new Row($cells));
    $writer->addRow(Row::fromValues([
        'C', '', 'EX102', 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)', '',
        '17/10/2026', '08:00', '09:30',
    ]));
    $writer->close();

    try {
        // Spreadsheet writers can omit cached values; mirror the RAW Master XML.
        $archive = new ZipArchive;
        expect($archive->open($path))->toBeTrue();
        $sheetPath = 'xl/worksheets/sheet2.xml';
        $xml = new DOMDocument;
        $xml->loadXML($archive->getFromName($sheetPath));
        $xpath = new DOMXPath($xml);
        $cachedCell = $xpath->query('//*[local-name() = "c" and @r = "J2"]')->item(0);
        $cachedCell->setAttribute('t', 'str');
        $cachedCell->appendChild($xml->createElementNS($cachedCell->namespaceURI, 'v', 'KTT1.08'));
        $archive->addFromString($sheetPath, $xml->saveXML());
        $archive->close();

        $form = fn () => [
            'academic_period_id' => $semester->id,
            'file' => new UploadedFile($path, 'raw-master.xlsx', null, null, true),
        ];
        $url = route('admin.exams.period.preview', 'uts');
        $this->actingAs($otherActor)->post($url, $form())->assertForbidden();
        $response = $this->actingAs($actor)->post($url, $form())->assertOk()
            ->assertSee('1 ganjil · 1 genap')
            ->assertSee('KTT1.08')
            ->assertSee('Tanggal atau jam final berada di luar rentang pelaksanaan ujian.')
            ->assertSee('Peserta belum ditemukan di KRS semester yang dipilih.')
            ->assertDontSee('CATATAN_INTERNAL_UNIK')
            ->assertDontSee('0121');
        expect(ExamClassSchedule::count())->toBe(0);
        $token = $response->viewData('token');
        $confirm = route('admin.exams.period.confirm', 'uts');
        $list = route('admin.exams.period.uts', ['academic_period_id' => $semester->id]);

        $this->actingAs($otherActor)->post($confirm, ['token' => $token])->assertForbidden();
        $secondAdmin = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
        $secondAdmin->assignRole(Role::findOrCreate('admin'));
        $this->actingAs($secondAdmin)->post($confirm, ['token' => $token])->assertSessionHasErrors('token');

        $this->actingAs($actor)->post(route('admin.exams.period.confirm', 'uas'), ['token' => $token])
            ->assertSessionHasErrors('token');
        $this->post($confirm, ['token' => $token])->assertRedirect($list);
        $draft = ExamClassSchedule::sole();
        expect($draft->course_code)->toBe('EX101')
            ->and($draft->preview_participants)->toBe(2)
            ->and($draft->import_data['room_2'])->toBe('KTT1.08')
            ->and($draft->import_data)->not->toHaveKey('UNIK')
            ->and($period->fresh()->published_at)->toBeNull();

        $this->get($list)->assertOk()->assertSee('EX101')->assertDontSee('EX102')
            ->assertSee('Draft')->assertSee('Pratinjau Impor');
        $draft->update(['course_name' => 'Data jadwal tersimpan']);
        $nextPreview = $this->post($url, $form())->assertOk();
        $this->post($confirm, ['token' => $nextPreview->viewData('token')])->assertRedirect($list);
        expect(ExamClassSchedule::count())->toBe(1)
            ->and($draft->fresh()->course_name)->toBe('Data jadwal tersimpan');

        $draft->forceFill([
            'admin_input' => ['assessment' => strtolower(ExamPlottingOptions::NO_ASSESSMENT)],
            'import_data' => [], 'proposed_starts_at' => null, 'proposed_ends_at' => null,
        ])->save();
        $enrichment = $this->post($url, $form())->assertOk();
        $this->post($confirm, ['token' => $enrichment->viewData('token')])->assertRedirect($list);
        expect($draft->fresh()->proposed_starts_at)->toBeNull()
            ->and($draft->fresh()->proposed_ends_at)->toBeNull()
            ->and($draft->fresh()->import_data['room_2'])->toBe('KTT1.08');

        $stalePreview = $this->post($url, $form())->assertOk();
        $period->update(['exam_ends_at' => '2026-10-07 17:00']);
        $this->post($confirm, ['token' => $stalePreview->viewData('token')])->assertSessionHasErrors('token');
    } finally {
        unlink($path);
    }
});
