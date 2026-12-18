<?php

use App\Models\Room;
use App\Models\RoomBookingRequest;
use App\Models\RoomWeeklyPattern;
use App\Models\StudentFinalProject;
use App\Services\RoomAvailabilityService;
use App\Services\SidangTaExecutionExport;
use App\Services\SidangTaExecutionInfoService;
use App\Services\SidangTaExecutionOutcomeService;
use App\Services\SidangTaPlottingImportService;
use App\Services\SidangTaStaffScheduling;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TaRoomScenario;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-19 09:00:00', 'Asia/Jakarta'));
    $this->domainScenario = TaRoomScenario::make();
});

function executionDomainFile(array $rows, bool $withTaType = false): string
{
    $path = tempnam(sys_get_temp_dir(), 'execution-domain-').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(new Row(array_map(fn ($v) => new StringCell($v, null), ['Peserta TA', '', '', '', '', '', '', '', '', 'Plotting Jadwal'])));
    $headers = ['Periode Sidang TA', 'NIM', 'Nama Mahasiswa', 'Program Studi', 'Status Pengajuan', 'Kelompok Keahlian', 'Judul TA', 'Kode Dosen Pembimbing 1', 'Kode Dosen Pembimbing 2', 'Hari', 'Tanggal', 'Jam Mulai', 'Jam Selesai', "Ruang\n(diisi oleh AKD)", 'Kode Penguji 1', 'Kode Penguji 2'];
    if ($withTaType) {
        $headers[] = 'Tipe TA';
    }
    $writer->addRow(new Row(array_map(fn ($v) => new StringCell($v, null), $headers)));
    foreach ($rows as $values) {
        $writer->addRow(new Row(array_map(fn ($v) => $v instanceof DateTimeInterface ? new DateTimeCell($v, null) : (is_float($v) || is_int($v) ? new NumericCell($v, null) : new StringCell((string) $v, null)), $values)));
    }
    $writer->close();

    return $path;
}
function executionDomainRow(array $s, array $override = []): array
{
    return array_replace([$s['period']->name, $s['student']->student_number, 'Peserta Excel', 'Informatika', 'Disetujui', 'KK Excel', 'Judul Excel', '001', '002', 'Senin', 46349, 8 / 24, 9.5 / 24, '', '003', '004'], $override);
}
function executionDomainBooked(array $s)
{
    $booking = RoomBookingRequest::create(['user_id' => $s['reviewer']->id, 'room_id' => $s['rooms']['a']->id, 'type' => 'single', 'start_date' => '2026-11-23', 'end_date' => '2026-11-23', 'start_time' => '08:00', 'end_time' => '09:30', 'purpose' => 'Sidang', 'participants' => 1, 'status' => 'approved', 'booking_origin' => 'sidang_ta', 'sidang_ta_registration_id' => $s['registration']->id]);
    $booking->occurrences()->create(['usage_date' => '2026-11-23', 'start_time' => '08:00', 'end_time' => '09:30']);

    return $s['registration']->roomSchedule()->create(['student_number' => $s['student']->student_number, 'state' => 'confirmed', 'was_confirmed' => true, 'room_booking_request_id' => $booking->id]);
}

test('staff search keeps a program together and exhausts both wings before going upstairs', function () {
    $s = $this->domainScenario;
    $s['rooms']['a']->update(['building' => 'Gedung A', 'room_code' => 'KTT1.09']);
    $s['rooms']['b']->update(['building' => 'Gedung A', 'room_code' => 'KTT1.08']);
    $s['rooms']['lab']->update(['building' => 'Gedung A', 'room_code' => 'KTT1.22']);
    $s['rooms']['unknown']->update(['building' => 'Gedung A', 'room_code' => 'KTT2.02']);
    $otherBuilding = Room::create(['room_code' => 'B-CLS-101', 'name' => 'B-CLS-101', 'building' => 'Gedung B', 'capacity' => 20,
        'label' => 'KELAS', 'status' => 'Dapat Dipakai']);
    $anchor = executionDomainBooked($s);
    $target = $s['registration']->replicate(['public_id']);
    $target->forceFill(['student_number' => '1110002', 'study_program' => 'S1 Informatika - Kampus Surabaya'])->save();

    $search = function (string $date = '2026-11-23', string $start = '08:00', string $end = '09:30') use ($s, $target) {
        $options = app(SidangTaStaffScheduling::class)->preview($s['reviewer'], $target, $date, $start, $end)['options'];

        return collect($options)->pluck('candidate.room_code')->all();
    };

    expect($search())->toBe(['KTT1.08', 'KTT1.22', 'KTT2.02', $otherBuilding->room_code])
        ->and($search(start: '09:30', end: '11:00')[0])->toBe('KTT1.09')
        ->and($search('2026-11-24')[0])->toBe('KTT1.08');

    RoomWeeklyPattern::create(['academic_period_id' => $s['academic']->id, 'room_id' => $s['rooms']['b']->id,
        'weekday' => 1, 'reference_date' => '2026-11-09', 'start_time' => '08:50:00',
        'end_time' => '09:45:00', 'source_identity' => 'classroom-overlap']);
    expect($search())->toBe(['KTT1.22', 'KTT2.02', $otherBuilding->room_code]);

    $busy = RoomBookingRequest::create(['user_id' => $s['reviewer']->id, 'room_id' => $s['rooms']['lab']->id,
        'type' => 'single', 'start_date' => '2026-11-23', 'end_date' => '2026-11-23', 'start_time' => '08:00',
        'end_time' => '09:30', 'purpose' => 'Sesi lain', 'participants' => 1, 'status' => 'approved']);
    $busy->occurrences()->create(['usage_date' => '2026-11-23', 'start_time' => '08:00', 'end_time' => '09:30']);
    expect($search())->toBe(['KTT2.02', $otherBuilding->room_code]);

    $anchor->booking->update(['room_id' => $s['rooms']['unknown']->id]);
    expect($search(start: '10:00', end: '11:00')[0])->toBe('KTT1.08');
    $s['rooms']['unknown']->update(['status' => 'Tidak Dapat Dipakai']);
    $s['rooms']['a']->update(['status' => 'Tidak Dapat Dipakai']);
    expect($search())->toBe([$otherBuilding->room_code]);
});

test('blank plotting rows follow the same proximity rule and keep the times in Excel', function () {
    $s = $this->domainScenario;
    $s['rooms']['a']->update(['building' => 'Gedung A', 'room_code' => 'KTT1.09']);
    $s['rooms']['b']->update(['building' => 'Gedung A', 'room_code' => 'KTT1.08']);
    $s['rooms']['lab']->update(['building' => 'Gedung A', 'room_code' => 'KTT1.02']);
    $s['rooms']['unknown']->update(['building' => 'Gedung A', 'room_code' => 'KTT2.02']);
    $anchor = $s['registration']->replicate(['public_id']);
    $anchor->forceFill(['student_number' => '1110002'])->save();
    $path = executionDomainFile([
        executionDomainRow($s),
        executionDomainRow($s, [1 => $anchor->student_number, 13 => 'KTT1.09']),
    ]);
    try {
        $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }

    expect($result['errors'])->toBeEmpty()
        ->and($anchor->roomSchedule()->sole()->booking->room->room_code)->toBe('KTT1.09');
    $booking = $s['registration']->roomSchedule()->sole()->booking;
    expect($booking->room->room_code)->toBe('KTT1.08')
        ->and($booking->occurrences()->sole()->only(['start_time', 'end_time']))
        ->toBe(['start_time' => '08:00:00', 'end_time' => '09:30:00']);
});

test('manual recommendations avoid a different program even when its classroom is free at the requested time', function () {
    $s = $this->domainScenario;
    $staff = app(SidangTaStaffScheduling::class);
    $anchorRoom = $s['rooms']['a'];
    $anchorRoom->update(['room_code' => 'KTT1.06', 'building' => 'Gedung A']);
    $otherRoom = $s['rooms']['b'];
    $otherRoom->update(['room_code' => 'KTT1.07', 'building' => 'Gedung A']);
    $target = $s['registration']->replicate();
    $target->forceFill(['student_number' => '1110002', 'study_program' => 'Sains Data'])->save();
    foreach (['lab', 'unknown'] as $room) {
        $s['rooms'][$room]->update(['status' => 'Tidak Dapat Dipakai']);
    }
    $preview = fn () => $staff->preview($s['reviewer'], $target, '2026-11-23', '10:00', '11:30')['options'];
    $oldToken = $preview()[0]['token'];
    executionDomainBooked($s);
    $options = $preview();
    expect($options[0]['candidate']['room_code'])->toBe('KTT1.07')
        ->and($options[0]['recommended'])->toBeTrue()
        ->and($options[1]['candidate']['room_code'])->toBe('KTT1.06')
        ->and($options[1]['other_program'])->toBeTrue();
    expect(fn () => $staff->confirm($s['reviewer'], $target, $oldToken))->toThrow(HttpException::class, 'Ruang kini dipakai prodi lain');
    $otherRoom->update(['status' => 'Tidak Dapat Dipakai']);
    $fallback = $preview()[0];
    expect($fallback['recommended'])->toBeFalse()->and($fallback['other_program'])->toBeTrue();
    expect($staff->confirm($s['reviewer'], $target, $fallback['token'])->booking->room_id)->toBe($anchorRoom->id);
});

test('blank imports separate programs for the day while explicit room choices can use a different slot', function () {
    $s = $this->domainScenario;
    executionDomainBooked($s);
    foreach (['b', 'lab', 'unknown'] as $room) {
        $s['rooms'][$room]->update(['status' => 'Tidak Dapat Dipakai']);
    }
    $target = $s['registration']->replicate();
    $target->forceFill(['student_number' => '1110002', 'study_program' => 'Sains Data'])->save();
    $slot = [1 => $target->student_number, 11 => '10:00', 12 => '11:30'];
    $service = app(SidangTaPlottingImportService::class);
    $blank = executionDomainFile([executionDomainRow($s, $slot)]);
    $specified = executionDomainFile([executionDomainRow($s, $slot + [13 => $s['rooms']['a']->room_code])]);
    try {
        $automatic = $service->import($s['reviewer'], $s['period'], $blank);
        expect($automatic['errors'][0]['message'])->toContain('dipakai prodi lain')
            ->and($target->roomSchedule()->sole()->room_booking_request_id)->toBeNull();

        $manual = $service->import($s['reviewer'], $s['period'], $specified);
        expect($manual['errors'])->toBeEmpty()
            ->and($target->roomSchedule()->sole()->booking->room_id)->toBe($s['rooms']['a']->id);
    } finally {
        unlink($blank);
        unlink($specified);
    }
});

test('a confirmed lecturer booking linked to Sidang TA reserves its room for the program that day', function () {
    $s = $this->domainScenario;
    $s['rooms']['a']->update(['room_code' => 'KTT1.06', 'building' => 'Gedung A']);
    $s['rooms']['b']->update(['room_code' => 'KTT1.07', 'building' => 'Gedung A']);
    $linked = executionDomainBooked($s)->booking;
    $linked->update(['booking_origin' => 'ordinary']);
    $target = $s['registration']->replicate();
    $target->forceFill(['student_number' => '1110002', 'study_program' => 'Sains Data'])->save();
    $staff = app(SidangTaStaffScheduling::class);
    $search = fn ($date) => $staff->preview($s['reviewer'], $target, $date, '10:00', '11:30')['options'];

    $sameDay = $search('2026-11-23');
    $linkedOption = collect($sameDay)->firstWhere('candidate.room_code', 'KTT1.06');
    expect($sameDay[0]['candidate']['room_code'])->toBe('KTT1.07')
        ->and($linkedOption['other_program'])->toBeTrue()
        ->and($search('2026-11-24')[0]['candidate']['room_code'])->toBe('KTT1.06');

    $linked->update(['status' => 'cancelled']);
    expect($search('2026-11-23')[0]['candidate']['room_code'])->toBe('KTT1.06');
});

test('domain plotting with an empty room assigns a classroom at the exact Excel slot', function () {
    $s = $this->domainScenario;
    $s['rooms']['b']->update(['building' => 'Gedung A']);
    $s['rooms']['lab']->update(['label' => 'LAB', 'building' => 'Gedung A', 'room_code' => '0-LAB']);
    $path = executionDomainFile([executionDomainRow($s, [16 => 'Kelompok'])], withTaType: true);
    try {
        $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }
    expect($result['processed'])->toHaveCount(1)->and($result['errors'])->toBeEmpty();
    $context = $s['registration']->roomSchedule()->firstOrFail();
    expect($context->preferred_date->format('Y-m-d'))->toBe('2026-11-23')->and(substr($context->preferred_start_time, 0, 5))->toBe('08:00')
        ->and($context->preferred_room_id)->toBeNull()->and($context->booking->room_id)->toBe($s['rooms']['b']->id);
    $occurrence = $context->booking->occurrences()->sole();
    expect($occurrence->usage_date->toDateString())->toBe('2026-11-23')
        ->and($occurrence->start_time)->toBe('08:00:00')->and($occurrence->end_time)->toBe('09:30:00');
});

test('domain plotting books exact short and long slots for an active lab specified by code', function (string $end) {
    $s = $this->domainScenario;
    $lab = $s['rooms']['lab'];
    $lab->update(['label' => 'LAB']);
    $path = executionDomainFile([executionDomainRow($s, [10 => '23/11/2026', 11 => '08:00', 12 => $end, 13 => $lab->room_code, 16 => '  kELomPOK  '])], withTaType: true);
    try {
        $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }

    expect($result['processed'])->toHaveCount(1)->and($result['errors'])->toBeEmpty();
    $context = $s['registration']->roomSchedule()->firstOrFail();
    expect($context->planning_source)->toBe('import')
        ->and($context->preferred_date->format('Y-m-d'))->toBe('2026-11-23')
        ->and($context->preferred_start_time)->toBe('08:00:00')
        ->and($context->preferred_end_time)->toBe($end.':00')
        ->and($context->preferred_room_id)->toBe($lab->id)
        ->and($context->participant_data['ta_type'])->toBe('Kelompok')
        ->and($context->booking->room_id)->toBe($lab->id)
        ->and($context->booking->occurrences()->sole()->end_time)->toBe($end.':00');
})->with(['08:45', '10:15']);

test('domain plotting assigns explicit rooms immediately and reports weekly teaching conflicts for group rows', function (string $roomKey, string $label, bool $teaching) {
    $s = $this->domainScenario;
    $room = $s['rooms'][$roomKey];
    $room->update(['label' => $label]);
    $second = $s['registration']->replicate(['public_id']);
    $second->student_number = '1110002';
    $second->save();
    if ($teaching) {
        $pattern = RoomWeeklyPattern::create(['academic_period_id' => $s['academic']->id, 'room_id' => $room->id, 'weekday' => 5,
            'reference_date' => '2026-11-13', 'start_time' => '13:30:00', 'end_time' => '16:30:00',
            'description' => 'Praktikum Algoritma', 'source_identity' => 'friday-teaching']);
    }
    $slot = [10 => '27/11/2026', 11 => '13:30', 12 => '16:00', 13 => $room->room_code, 16 => 'Kelompok'];
    $path = executionDomainFile([
        executionDomainRow($s, $slot),
        executionDomainRow($s, [1 => $second->student_number] + $slot),
    ], withTaType: true);
    try {
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta'));
        $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }

    if ($teaching && $label === 'KELAS') {
        expect($result['processed'])->toBeEmpty()->and($result['errors'])->toHaveCount(2);
        foreach ($result['errors'] as $error) {
            expect($error['message'])->toContain('Preferensi plotting disimpan', 'bentrok dengan perkuliahan', '27/11/2026', '13.30–16.30', 'Praktikum Algoritma');
        }
        expect(RoomBookingRequest::count())->toBe(0);

        return;
    }

    expect($result['processed'])->toHaveCount(2)->and($result['errors'])->toBeEmpty();
    foreach ([$s['registration'], $second] as $registration) {
        $context = $registration->roomSchedule()->sole();
        expect($context->state)->toBe('completed')->and($context->booking->status)->toBe('approved')
            ->and($context->booking->room_id)->toBe($room->id)
            ->and($context->booking->occurrences()->sole()->end_time)->toBe('16:00:00');
    }
    if ($teaching) {
        $availability = app(RoomAvailabilityService::class);
        expect($availability->teachingOccurrences('2026-11-27', $room->id))->toHaveCount(1)
            ->and($availability->conflictingBookings([$pattern->toArray()], '2026-11-27', '2026-11-27'))->toBe([]);
        $occurrence = $second->roomSchedule()->sole()->booking->occurrences()->sole();
        $occurrence->update(['end_time' => '16:15:00']);
        expect($availability->conflictingBookings([$pattern->toArray()], '2026-11-27', '2026-11-27'))->toHaveCount(1);
    }
})->with([['a', 'KELAS', false], ['a', 'KELAS', true], ['lab', 'LAB', false], ['lab', 'LAB', true]]);

test('an imported LAB session cannot be shared across programs or overlapping slots', function (string $program, string $start) {
    $s = $this->domainScenario;
    $lab = $s['rooms']['lab'];
    $lab->update(['label' => 'LAB']);
    $second = $s['registration']->replicate();
    $second->forceFill(['student_number' => '1110002', 'study_program' => $program])->save();
    $path = executionDomainFile([
        executionDomainRow($s, [13 => $lab->room_code, 16 => 'Kelompok']),
        executionDomainRow($s, [1 => $second->student_number, 3 => 'Informatika', 11 => $start, 13 => $lab->room_code, 16 => 'Kelompok']),
    ], withTaType: true);
    try {
        $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }

    expect($result['processed'])->toHaveCount(1)->and($result['errors'])->toHaveCount(1)
        ->and($result['errors'][0]['message'])->toContain('bentrok dengan peminjaman ruangan')
        ->and($second->roomSchedule()->sole()->room_booking_request_id)->toBeNull();
})->with([['Sains Data', '08:00'], ['Informatika', '08:15']]);

test('domain plotting assigns explicit rooms before finding classrooms for blank rows', function () {
    $s = $this->domainScenario;
    $s['rooms']['a']->update(['building' => 'Gedung A']);
    $second = $s['registration']->replicate(['public_id']);
    $second->student_number = '1110002';
    $second->save();
    $path = executionDomainFile([executionDomainRow($s), executionDomainRow($s, [1 => $second->student_number, 13 => $s['rooms']['a']->room_code])]);
    try {
        $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }
    expect($result['processed'])->toHaveCount(2)->and($result['errors'])->toBeEmpty();
    expect($s['registration']->roomSchedule()->sole()->booking->room_id)->toBe($s['rooms']['b']->id);
    expect($second->roomSchedule()->sole()->booking->room_id)->toBe($s['rooms']['a']->id);
});

test('domain plotting leaves a blank room unassigned when every classroom is busy', function () {
    $s = $this->domainScenario;
    foreach ($s['rooms'] as $room) {
        RoomWeeklyPattern::create(['academic_period_id' => $s['academic']->id, 'room_id' => $room->id,
            'weekday' => 1, 'reference_date' => '2026-11-09', 'start_time' => '08:00:00',
            'end_time' => '09:30:00', 'source_identity' => 'busy-classroom-'.$room->id]);
    }
    $path = executionDomainFile([executionDomainRow($s)]);
    try {
        $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }
    expect($result['errors'][0]['message'])->toContain('Tidak ada ruang kelas');
    $context = $s['registration']->roomSchedule()->sole();
    expect($context->preferred_date->toDateString())->toBe('2026-11-23')->and($context->booking)->toBeNull();
});

test('domain plotting retries an identical room preference when the imported slot becomes free', function (string $label) {
    $s = $this->domainScenario;
    $s['rooms']['a']->update(['label' => $label]);
    $busy = RoomBookingRequest::create(['user_id' => $s['reviewer']->id, 'room_id' => $s['rooms']['a']->id, 'type' => 'single', 'start_date' => '2026-11-23', 'end_date' => '2026-11-23', 'start_time' => '08:00', 'end_time' => '09:30', 'purpose' => 'Sesi lain', 'participants' => 1, 'status' => 'approved']);
    $busy->occurrences()->create(['usage_date' => '2026-11-23', 'start_time' => '08:00', 'end_time' => '09:30']);
    $path = executionDomainFile([executionDomainRow($s, [13 => $s['rooms']['a']->room_code])]);
    try {
        $service = app(SidangTaPlottingImportService::class);
        $first = $service->import($s['reviewer'], $s['period'], $path);
        expect($first['errors'])->toHaveCount(1)
            ->and($first['errors'][0]['message'])->toContain('Preferensi plotting disimpan', 'bentrok dengan peminjaman ruangan');
        $context = $s['registration']->roomSchedule()->firstOrFail();
        expect($context->preferred_room_id)->toBe($s['rooms']['a']->id)->and($context->room_booking_request_id)->toBeNull();
        $busy->update(['status' => 'cancelled']);

        $second = $service->import($s['reviewer'], $s['period'], $path);
        expect($second['processed'])->toHaveCount(1)->and($second['errors'])->toBeEmpty();
        expect($context->fresh()->booking->room_id)->toBe($s['rooms']['a']->id);
        $third = $service->import($s['reviewer'], $s['period'], $path);
        expect($third['skipped'])->toHaveCount(1)->and(RoomBookingRequest::count())->toBe(2);
    } finally {
        unlink($path);
    }
})->with(['KELAS', 'LAB']);

test('plotting reimport replaces a conflicting slot while preserving a confirmed row from the same file', function () {
    $s = $this->domainScenario;
    $blockedRoom = $s['rooms']['a'];
    RoomWeeklyPattern::create(['academic_period_id' => $s['academic']->id, 'room_id' => $blockedRoom->id,
        'weekday' => 1, 'reference_date' => '2026-11-09', 'start_time' => '08:00:00',
        'end_time' => '09:30:00', 'source_identity' => 'plotting-reimport']);
    $confirmed = $s['registration']->replicate(['public_id']);
    $confirmed->forceFill(['student_number' => '1110002'])->save();
    $previous = executionDomainFile([
        executionDomainRow($s, [13 => $blockedRoom->room_code]),
        executionDomainRow($s, [1 => $confirmed->student_number, 13 => $s['rooms']['b']->room_code]),
    ]);
    $corrected = executionDomainFile([
        executionDomainRow($s, [10 => '24/11/2026', 11 => '10:00', 12 => '11:30', 13 => $blockedRoom->room_code]),
        executionDomainRow($s, [1 => $confirmed->student_number, 10 => '24/11/2026', 11 => '13:00', 12 => '14:30', 13 => $blockedRoom->room_code]),
    ]);
    try {
        $this->actingAs($s['reviewer']);
        $upload = fn (string $path) => $this->post(route('admin.sidang-ta-execution.import'), [
            'period' => $s['period']->getRouteKey(), 'file' => new UploadedFile($path, 'plotting.xlsx', test: true),
        ]);
        $upload($previous)->assertSessionHas('import_result', fn ($result) => count($result['processed']) === 1
            && count($result['errors']) === 1 && str_contains($result['errors'][0]['message'], 'bentrok dengan perkuliahan'));
        $plan = $s['registration']->roomSchedule()->sole();
        expect($plan->preferred_date->toDateString())->toBe('2026-11-23')
            ->and($plan->preferred_start_time)->toBe('08:00:00')
            ->and($plan->preferred_end_time)->toBe('09:30:00')
            ->and($plan->booking)->toBeNull();
        $this->get(route('admin.sidang-ta-execution.index', ['period' => $s['period']->getRouteKey()]))
            ->assertOk()->assertSee('08:00–09:30 WIB')->assertSee('Rencana');
        $export = app(SidangTaExecutionExport::class)->download(collect([$s['registration']]))->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($export);
        try {
            $rows = iterator_to_array($reader->getSheetIterator()->current()->getRowIterator());
            expect(array_slice(end($rows)->toArray(), 10, 4))->toBe(['23/11/2026', '08:00', '09:30', '']);
        } finally {
            $reader->close();
            unlink($export);
        }

        $original = $confirmed->roomSchedule()->sole();
        $upload($corrected)->assertSessionHas('import_result', fn ($result) => count($result['processed']) === 1
            && count($result['skipped']) === 1 && $result['errors'] === []);
        $booking = $plan->fresh()->booking;
        $occurrence = $booking->occurrences()->sole();
        expect($booking->room_id)->toBe($blockedRoom->id)
            ->and($occurrence->usage_date->toDateString())->toBe('2026-11-24')
            ->and($occurrence->start_time)->toBe('10:00:00')
            ->and($occurrence->end_time)->toBe('11:30:00')
            ->and($original->fresh()->getRawOriginal())->toBe($original->getRawOriginal())
            ->and($original->booking->occurrences()->sole()->start_time)->toBe('08:00:00');
    } finally {
        unlink($previous);
        unlink($corrected);
    }
});

test('a plotting import preserves a manual draft even before its room is booked', function () {
    $s = $this->domainScenario;
    $plan = $s['registration']->roomSchedule()->create(['student_number' => $s['student']->student_number,
        'planning_source' => 'system', 'preferred_date' => '2026-11-25',
        'preferred_start_time' => '09:00:00', 'preferred_end_time' => '10:30:00']);
    $before = $plan->fresh()->getRawOriginal();
    $path = executionDomainFile([executionDomainRow($s)]);
    try {
        $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }

    expect($result['skipped'])->toHaveCount(1)
        ->and($plan->fresh()->getRawOriginal())->toBe($before)
        ->and($plan->fresh()->preferred_date->toDateString())->toBe('2026-11-25')
        ->and($plan->fresh()->booking)->toBeNull();
});

test('domain plotting defaults an empty TA type to individual and rejects other values', function () {
    $s = $this->domainScenario;
    $service = app(SidangTaPlottingImportService::class);
    foreach (['Tim' => 'errors', ' ' => 'processed'] as $type => $group) {
        $path = executionDomainFile([executionDomainRow($s, [16 => $type])], withTaType: true);
        try {
            $result = $service->import($s['reviewer'], $s['period'], $path);
        } finally {
            unlink($path);
        }
        expect($result[$group])->toHaveCount(1);
    }

    expect(app(SidangTaExecutionInfoService::class)->forRegistration($s['registration']->fresh())['ta_type'])->toBe('Individu');
});

test('domain plotting rejects labs by name and rejects inactive labs or aula by code', function () {
    $s = $this->domainScenario;
    $lab = $s['rooms']['lab'];
    foreach ([['LAB', 'Dapat Dipakai', $lab->name], ['LAB', 'Tidak Dapat Dipakai', $lab->room_code], ['AULA', 'Dapat Dipakai', $lab->room_code]] as [$label, $status, $reference]) {
        $lab->update(compact('label', 'status'));
        $path = executionDomainFile([executionDomainRow($s, [13 => $reference])]);
        try {
            $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
        } finally {
            unlink($path);
        }

        expect($result['errors'])->toHaveCount(1)->and($result['processed'])->toBeEmpty();
        $plan = $s['registration']->roomSchedule()->sole();
        expect($plan->preferred_date->toDateString())->toBe('2026-11-23')
            ->and($plan->preferred_start_time)->toBe('08:00:00')
            ->and($plan->preferred_room_id)->toBeNull()
            ->and($plan->booking)->toBeNull();
    }
});

test('domain plotting rejects conflicting duplicates invalid rooms wrong periods and unapproved participants', function () {
    $s = $this->domainScenario;
    $path = executionDomainFile([executionDomainRow($s), executionDomainRow($s, [6 => 'Different'])]);
    try {
        $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }
    expect($result['processed'])->toBeEmpty()->and($result['errors'])->toHaveCount(2);
    foreach ([[13 => 'NOT-REGISTERED-128'], [0 => 'Other period'], [1 => '00009999']] as $override) {
        $path = executionDomainFile([executionDomainRow($s, $override)]);
        try {
            $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
        } finally {
            unlink($path);
        }
        expect($result['processed'])->toBeEmpty();
        expect(count($result['errors']) + count($result['skipped']))->toBe(1);
    }
});

test('domain finalized info remains frozen after academic and imported participant changes', function () {
    $s = $this->domainScenario;
    StudentFinalProject::create(['student_number' => $s['student']->student_number, 'thesis_title_id' => 'Original title', 'advisor_1' => '001']);
    executionDomainBooked($s);
    app(SidangTaExecutionInfoService::class)->capture($s['registration']);
    StudentFinalProject::where('student_number', $s['student']->student_number)->update(['thesis_title_id' => 'Changed title']);
    $path = executionDomainFile([executionDomainRow($s)]);
    try {
        $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }
    expect($result['processed'])->toBeEmpty();
    $dto = app(SidangTaExecutionInfoService::class)->forRegistration($s['registration']->fresh(), true);
    expect($dto['title'])->toBe('Original title')->and($dto['room_id'])->toBe($s['rooms']['a']->id);
});

test('domain results require confirmed approved execution and keep registration audit separate', function () {
    $s = $this->domainScenario;
    $service = app(SidangTaExecutionOutcomeService::class);
    expect(fn () => $service->set($s['reviewer'], $s['registration'], 'passed', 0))->toThrow(ValidationException::class);
    $context = executionDomainBooked($s);
    $logs = $s['registration']->logs()->count();
    $context = $service->set($s['reviewer'], $s['registration'], 'passed', $context->lock_version, 'Lulus');
    expect($context->result_status)->toBe('passed')->and($context->executionLogs()->count())->toBe(1);
    expect(fn () => $service->set($s['reviewer'], $s['registration'], 'failed', $context->lock_version - 1))->toThrow(HttpException::class);
    $context = $service->set($s['reviewer'], $s['registration'], 'pending', $context->lock_version);
    expect($context->result_status)->toBe('pending')->and($s['registration']->fresh()->status)->toBe('approved')->and($s['registration']->logs()->count())->toBe($logs)->and($context->executionLogs()->count())->toBe(2);
});

test('domain execution export preserves leading zero text and never writes user formulas', function () {
    $s = $this->domainScenario;
    $s['registration']->roomSchedule()->create(['student_number' => $s['student']->student_number, 'participant_data' => ['advisor_1_code' => '001', 'title' => '=SUM(1,2)']]);
    $response = app(SidangTaExecutionExport::class)->download(collect([$s['registration']]));
    $path = $response->getFile()->getPathname();
    $zip = new ZipArchive;
    $zip->open($path);
    $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $strings = $zip->getFromName('xl/sharedStrings.xml') ?: '';
    expect($xml)->not->toContain('<f>');
    expect($xml.$strings)->toContain('001')->toContain('=SUM(1,2)');
    $zip->close();
    unlink($path);
});

test('domain plotting template and scheduled export use day month year dates', function () {
    $s = $this->domainScenario;
    executionDomainBooked($s);
    $service = app(SidangTaExecutionExport::class);
    foreach ([$service->downloadTemplate(), $service->download(collect([$s['registration']]))] as $response) {
        $path = $response->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($path);
        $third = null;
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $rowNumber = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    if (++$rowNumber === 3) {
                        $third = $row->toArray();
                        break 2;
                    }
                }
            }
        } finally {
            $reader->close();
            unlink($path);
        }
        expect($third[10] ?? null)->toBe('23/11/2026');
        expect($third[16] ?? null)->toBe('Individu');
    }
});

test('domain import requires reviewer permission and readable valid headers', function () {
    $s = $this->domainScenario;
    expect(fn () => app(SidangTaPlottingImportService::class)->import($s['owner'], $s['period'], '/missing.xlsx'))->toThrow(HttpException::class);
    expect(fn () => app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], '/missing.xlsx'))->toThrow(ValidationException::class);
    expect(fn () => app(SidangTaExecutionOutcomeService::class)->set($s['owner'], $s['registration'], 'passed', 0))->toThrow(HttpException::class);
});

test('domain plotting rejects formula cells and invalid dates without partial writes', function () {
    $s = $this->domainScenario;
    foreach ([[6 => '=HYPERLINK("https://example.test","x")'], [10 => '2026-02-30'], [11 => '25:00'], [12 => '08:00'], [12 => '07:30']] as $override) {
        $path = executionDomainFile([executionDomainRow($s, $override)]);
        try {
            $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
        } finally {
            unlink($path);
        }
        expect($result['errors'])->toHaveCount(1)->and($result['processed'])->toBeEmpty();
        expect($s['registration']->roomSchedule()->exists())->toBeFalse();
    }
});

test('domain plotting repeated identical rows do not increment metadata versions', function () {
    $s = $this->domainScenario;
    $path = executionDomainFile([executionDomainRow($s), executionDomainRow($s)]);
    try {
        $first = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
        $version = $s['registration']->roomSchedule()->firstOrFail()->lock_version;
        $second = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
    } finally {
        unlink($path);
    }
    expect($first['processed'])->toHaveCount(1)->and($first['skipped'])->toHaveCount(1)->and($second['processed'])->toBeEmpty();
    expect($s['registration']->roomSchedule()->firstOrFail()->lock_version)->toBe($version);
});

test('domain plotting reads formatted Excel date objects and strict textual dates', function () {
    $s = $this->domainScenario;
    foreach ([new DateTimeImmutable('2026-11-23'), '23/11/2026'] as $date) {
        $path = executionDomainFile([executionDomainRow($s, [10 => $date, 11 => '08.00', 12 => '09.30'])]);
        try {
            $result = app(SidangTaPlottingImportService::class)->import($s['reviewer'], $s['period'], $path);
        } finally {
            unlink($path);
        }
        expect($result['errors'])->toBeEmpty();
        expect($s['registration']->roomSchedule()->firstOrFail()->preferred_date->format('Y-m-d'))->toBe('2026-11-23');
    }
});
