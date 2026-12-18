<?php

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\ExamProctorProfile;
use App\Models\Room;
use App\Models\RoomBookingRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

it('protects proctor assignment, prevents overlapping duties and hides cancelled rooms', function () {
    $semester = AcademicPeriod::create([
        'year' => '2026/2027', 'semester' => 1, 'label' => 'Ganjil', 'start_date' => '2026-08-01',
        'end_date' => '2027-01-31', 'is_active' => true,
    ]);
    $period = ExamPeriod::create([
        'academic_period_id' => $semester->id, 'type' => 'uts',
        'plotting_starts_at' => '2026-09-01 08:00', 'plotting_ends_at' => '2026-09-29 17:00',
        'exam_starts_at' => '2026-10-01 08:00', 'exam_ends_at' => '2026-10-06 17:00',
    ]);
    $class = ExamClassSchedule::create([
        'exam_period_id' => $period->id, 'course_code' => 'EX801', 'course_class' => 'A',
        'course_name' => 'Ujian Pengawasan', 'preview_participants' => 2, 'import_data' => [],
    ]);

    $admin = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $admin->assignRole(Role::findOrCreate('admin'));
    $staffRole = Role::findOrCreate('Pelaksana');
    $staff = User::factory()->create(['name' => 'Pegawai Uji', 'auth_source' => 'sso', 'status' => 'active', 'must_change_password' => false]);
    $staff->forceFill(['sso_staff_number' => '000991'])->save();
    $staff->assignRole($staffRole);
    $unassigned = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
    $unassigned->assignRole($staffRole);

    [$first, $second] = array_map(function ($code) use ($admin, $class): RoomBookingRequest {
        $room = Room::create(['room_code' => $code, 'name' => $code, 'building' => 'A', 'capacity' => 20,
            'label' => 'KELAS', 'status' => 'Dapat Dipakai']);
        return RoomBookingRequest::create([
            'room_id' => $room->id, 'user_id' => $admin->id, 'type' => 'single',
            'start_date' => '2026-10-02', 'end_date' => '2026-10-02',
            'start_time' => '08:00', 'end_time' => '10:00', 'purpose' => 'UTS', 'participants' => 1, 'status' => 'approved',
            'booking_origin' => 'exam', 'exam_class_schedule_id' => $class->id,
        ]);
    }, ['KTT1.01', 'KTT1.02']);

    $own = route('exams.proctor.index');
    $assign = route('admin.exam-proctors.assign', $first);
    $this->actingAs($staff)->get($own)->assertForbidden();
    $this->put($assign, ['user_id' => $staff->id])->assertForbidden();
    $this->actingAs($admin)->get(route('admin.employees.index'))->assertOk()->assertSee('000991');
    $this->getJson(route('admin.exam-proctors.candidates', ['q' => '000991']))->assertOk()
        ->assertJsonCount(1)->assertJsonPath('0.id', $staff->id);
    $this->get(route('admin.exam-proctors.index'))->assertOk()->assertSee('Ujian Pengawasan');
    $this->put($assign, ['user_id' => $unassigned->id])->assertSessionHasErrors('user_id');
    $this->put($assign, ['user_id' => $staff->id])->assertSessionHasNoErrors()->assertRedirect();
    $this->put(route('admin.exam-proctors.assign', $second), ['user_id' => $staff->id])->assertSessionHasErrors('user_id');

    $this->actingAs($staff)->get($own)->assertOk()->assertSee('KTT1.01')->assertDontSee('KTT1.02');
    Storage::fake('local');
    $form = route('exams.proctor.profile.show', $first);
    $store = route('exams.proctor.profile.store', $first);
    $photo = route('exams.proctor.profile.photo', $first);
    $this->get($form)->assertOk()->assertSee('Foto KTP');
    $data = fn () => [
        'phone' => '081234567890', 'identity_number' => '000991', 'account_number' => '00123456789',
        'bank' => 'mandiri', 'account_holder' => 'Pegawai Uji', 'confirmed' => '1',
        'photo' => UploadedFile::fake()->createWithContent('ktp.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/1ioAAAAASUVORK5CYII='
        )),
    ];
    $this->post($store, [...$data(), 'bank' => 'GO PAY'])->assertSessionHasErrors('bank');
    $this->post($store, $data())->assertSessionHasNoErrors()->assertRedirect($own);
    $profile = ExamProctorProfile::sole();
    expect($profile->account_number)->toBe('00123456789')
        ->and($profile->getRawOriginal('account_number'))->not->toBe('00123456789');
    Storage::disk('local')->assertExists($profile->photo_path);
    $this->get($own)->assertOk()->assertSee('MANDIRI')->assertSee('6789')->assertDontSee('00123456789');
    $this->get($photo)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->post($store, $data())->assertConflict();
    $this->actingAs($unassigned)->get($photo)->assertForbidden();
    $this->get($own)->assertForbidden();
    $first->update(['status' => 'cancelled']);
    $this->actingAs($staff)->get($own)->assertForbidden();

    $this->actingAs($admin)->put(route('admin.exam-proctors.assign', $second), ['user_id' => $staff->id])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->put(route('admin.exam-proctors.assign', $second), ['user_id' => null])->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($staff)->get($own)->assertForbidden();
});
