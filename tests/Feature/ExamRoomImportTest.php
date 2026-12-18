<?php

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Room;
use App\Models\RoomBookingRequest;
use App\Models\Student;
use App\Models\StudentCourse;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Role;

it('allocates RAW Master rooms on confirmation with separate permission, preserves clashes and keeps occupied bookings on reimport', function () {
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil',
        'start_date' => '2026-08-01', 'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $period = ExamPeriod::create([
        'academic_period_id' => $semester->id, 'type' => 'uts',
        'plotting_starts_at' => '2026-09-01 08:00', 'plotting_ends_at' => '2026-09-29 17:00',
        'exam_starts_at' => '2026-10-01 08:00', 'exam_ends_at' => '2026-10-06 17:00',
    ]);
    $admin = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $admin->assignRole(Role::findOrCreate('Akademik'));
    $importer = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $adminRole = Role::findOrCreate('admin');
    $adminRole->revokePermissionTo('exams_assign_room');
    $importer->assignRole($adminRole);
    $rooms = [];
    foreach (['KTT1.02', 'KTT1.08', 'KTT2.02', 'B-CLS-101'] as $code) {
        $rooms[$code] = Room::create([
            'room_code' => $code, 'name' => $code, 'building' => str_starts_with($code, 'B-') ? 'Gedung B' : 'Gedung A',
            'label' => 'KELAS', 'capacity' => 25, 'status' => 'Dapat Dipakai',
        ]);
    }
    $busy = RoomBookingRequest::create([
        'room_id' => $rooms['KTT1.08']->id, 'user_id' => $admin->id, 'type' => 'single', 'status' => 'pending',
        'start_date' => '2026-10-03', 'end_date' => '2026-10-03', 'start_time' => '09:00', 'end_time' => '10:30',
        'purpose' => 'Peminjaman umum', 'participants' => 1,
    ]);
    $busy->occurrences()->create(['usage_date' => '2026-10-03', 'start_time' => '09:00', 'end_time' => '10:30']);

    $student = Student::create([
        'student_number' => '0001001', 'name' => 'Mahasiswa Uji', 'academic_year' => 2024,
        'active_semester' => 4, 'study_program' => 'Informatika', 'status' => 'Aktif',
    ]);
    foreach (['AUTO', 'FIX', 'CLASH', 'DRAFT'] as $code) {
        StudentCourse::create([
            'student_number' => $student->student_number, 'course_code' => $code, 'course_name' => $code,
            'course_class' => 'A', 'academic_year' => $semester->year, 'semester' => 4, 'academic_period_id' => $semester->id,
        ]);
    }

    $path = tempnam(sys_get_temp_dir(), 'exam_room_import_');
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->getCurrentSheet()->setName('DATA MASTER');
    $writer->addRow(Row::fromValues(['Kode MK', 'Kelas', 'Jenis Assessment', 'Metode Pelaksanaan',
        'Jadwal Ujian Fix', 'Waktu Mulai', 'Waktu Selesai', 'Ruang Ujian 1 (NIM Ganjil)']));
    foreach (['AUTO' => '', 'FIX' => 'KTT1.02', 'CLASH' => 'KTT1.08', 'DRAFT' => ''] as $code => $room) {
        $complete = $code !== 'DRAFT';
        $writer->addRow(Row::fromValues([$code, 'A', 'MENGERJAKAN SOAL UJIAN',
            'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)',
            $complete ? '03/10/2026' : '', $complete ? '09:00' : '', $complete ? '10:30' : '', $room]));
    }
    $writer->close();

    try {
        $preview = fn () => $this->post(route('admin.exams.period.preview', 'uts'), [
            'academic_period_id' => $semester->id, 'file' => new UploadedFile($path, 'raw.xlsx', test: true),
        ])->assertOk();
        $confirm = route('admin.exams.period.confirm', 'uts');
        $this->actingAs($importer);
        $readOnly = $preview()->assertDontSee('Tetapkan ruang saat impor')->viewData('token');
        $this->post($confirm, ['token' => $readOnly, 'assign_rooms' => '1'])->assertForbidden();
        expect(ExamClassSchedule::count())->toBe(0);

        $this->actingAs($admin);
        $token = $preview()->assertSee('Tetapkan ruang saat impor')->viewData('token');
        expect(RoomBookingRequest::count())->toBe(1)->and(ExamClassSchedule::count())->toBe(0);
        $this->post($confirm, ['token' => $token, 'assign_rooms' => '1'])->assertSessionHasNoErrors()
            ->assertSessionHas('exam_import_rooms', fn ($result) => $result['assigned'] === 2
                && $result['issues'][0]['row'] === 4 && $result['issues'][0]['code'] === 'CLASH');

        $drafts = ExamClassSchedule::all()->keyBy('course_code');
        expect($drafts['FIX']->activeRoomBookings()->sole()->room_id)->toBe($rooms['KTT1.02']->id)
            ->and($drafts['AUTO']->activeRoomBookings()->sole()->room_id)->toBe($rooms['KTT2.02']->id)
            ->and($drafts['CLASH']->activeRoomBookings()->exists())->toBeFalse()
            ->and($drafts['CLASH']->proposed_starts_at->format('Y-m-d H:i'))->toBe('2026-10-03 09:00')
            ->and($drafts['DRAFT']->proposed_starts_at)->toBeNull()
            ->and($period->fresh()->published_at)->toBeNull();
        $repeat = $preview()->viewData('token');
        $this->post($confirm, ['token' => $repeat, 'assign_rooms' => '1'])->assertSessionHasNoErrors();
        expect(RoomBookingRequest::count())->toBe(3)->and($busy->fresh()->status)->toBe('pending');
        $busy->update(['status' => 'cancelled']);
        $retry = $preview()->viewData('token');
        $this->post($confirm, ['token' => $retry, 'assign_rooms' => '1'])
            ->assertSessionHas('exam_import_rooms', fn ($result) => $result['assigned'] === 1);
        expect($drafts['CLASH']->activeRoomBookings()->sole()->room_id)->toBe($rooms['KTT1.08']->id)
            ->and(RoomBookingRequest::count())->toBe(4);

        $this->actingAs($importer);
        $draftOnly = $preview()->viewData('token');
        $this->post($confirm, ['token' => $draftOnly])->assertSessionHasNoErrors()->assertSessionMissing('exam_import_rooms');
        expect(RoomBookingRequest::count())->toBe(4);

    } finally {
        unlink($path);
    }
});
