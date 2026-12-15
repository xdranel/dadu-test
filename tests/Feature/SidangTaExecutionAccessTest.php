<?php

use App\Models\Lecturer;
use App\Models\RoomBookingRequest;
use App\Models\User;
use Carbon\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TaRoomScenario;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-19 09:00:00', 'Asia/Jakarta'));
    $this->executionScenario = TaRoomScenario::make();
    $this->executionScenario['settings']->update(['duration_minutes' => 90,
        'break_start_time' => null, 'break_end_time' => null]);
});

test('student has a separate readonly execution page with plotting and history', function () {
    $s = $this->executionScenario;
    $this->actingAs($s['owner'])->get('/dashboard/sidang-ta-execution')->assertOk()
        ->assertDontSee('Info Sidang')->assertSee('Plotting Jadwal')->assertSee('Riwayat Pelaksanaan')
        ->assertSee(route('sidang-ta-execution.show', $s['registration']));
});

test('student cannot search or confirm through the legacy booking endpoints', function () {
    $s = $this->executionScenario;
    $this->actingAs($s['owner']);
    $this->post('/dashboard/sidang-ta-bookings/'.$s['registration']->getRouteKey().'/search', [])
        ->assertForbidden();
    $this->post('/dashboard/sidang-ta-bookings/'.$s['registration']->getRouteKey().'/confirm', [])
        ->assertForbidden();
    expect($s['registration']->roomSchedule()->exists())->toBeFalse();
});

test('execution admin index lists approved participants independently from execution settings', function () {
    $s = $this->executionScenario;
    $this->actingAs($s['reviewer'])->get('/dashboard/admin/sidang-ta-execution')->assertOk()
        ->assertSee($s['student']->student_number)->assertDontSee('Ringkasan hasil filter')->assertSee('Kelola Pelaksanaan');
});

test('student cannot write an execution result', function () {
    $s = $this->executionScenario;
    $this->actingAs($s['owner'])->post('/dashboard/admin/sidang-ta-execution/'.$s['registration']->getRouteKey().'/outcome',
        ['status' => 'passed', 'context_version' => 0])->assertForbidden();
    expect($s['registration']->fresh()->status)->toBe('approved');
});

test('execution scheduling URLs block students and read-only lecturers even with a valid staff preview', function () {
    $s = $this->executionScenario;
    $target = $s['registration'];
    $slot = ['date' => '2026-11-23', 'start_time' => '08:00', 'end_time' => '09:30'];
    $preview = route('admin.sidang-ta-execution.preview', $target);
    $confirm = route('admin.sidang-ta-execution.confirm', $target);
    $token = $this->actingAs($s['reviewer'])->postJson($preview, $slot)
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('options.0.token');
    $this->post($preview, $slot)->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    $lecturer = User::factory()->create(['status' => 'active']);
    $lecturer->assignRole(Role::findOrCreate('Pelaksana'));
    $lecturer->givePermissionTo(Permission::findOrCreate('sidang_ta_registration_view_execution'), 'sidang_ta_registration_review');
    Lecturer::create(['name' => 'Dosen Uji', 'lecturer_code' => 'DNSC', 'email_domain' => $lecturer->email,
        'study_program' => $target->study_program]);
    $this->actingAs($lecturer)->get(route('admin.sidang-ta-execution.show', $target))->assertOk();

    foreach ([$s['owner'], $lecturer] as $viewer) {
        $this->actingAs($viewer)->postJson($preview, $slot)->assertForbidden();
        $this->getJson(route('admin.sidang-ta-execution.plotting-rooms', [$target, ...$slot]))->assertForbidden();
        $this->postJson($confirm, ['preview_token' => $token])->assertForbidden();
        $this->postJson(route('admin.sidang-ta-execution.import'), ['period' => $s['period']->getRouteKey()])->assertForbidden();
    }

    expect($target->roomSchedule()->exists())->toBeFalse();
});

test('confirmation rejects invalid, expired, oversized and mismatched scheduling previews', function () {
    $s = $this->executionScenario;
    $target = $s['registration'];
    $slot = ['date' => '2026-11-23', 'start_time' => '08:00', 'end_time' => '09:30'];
    $confirm = route('admin.sidang-ta-execution.confirm', $target);
    $token = $this->actingAs($s['reviewer'])->postJson(route('admin.sidang-ta-execution.preview', $target), $slot)
        ->assertOk()->json('options.0.token');
    $other = $target->replicate();
    $other->forceFill(['student_number' => '1114444'])->save();
    $reviewer = User::factory()->create(['status' => 'active']);
    $reviewer->givePermissionTo('sidang_ta_registration_review');

    $this->postJson(route('admin.sidang-ta-execution.confirm', $other), ['preview_token' => $token])->assertConflict();
    $this->actingAs($reviewer)->postJson($confirm, ['preview_token' => $token])->assertConflict();
    $this->actingAs($s['reviewer'])->from(route('admin.sidang-ta-execution.show', $target))
        ->post($confirm, ['preview_token' => 'invalid-preview'])->assertSessionHasErrors('preview_token')
        ->assertSessionMissing('_old_input.preview_token');
    $this->postJson($confirm, ['preview_token' => str_repeat('a', 20001)])
        ->assertUnprocessable()->assertJsonValidationErrors('preview_token');
    $this->travel(15)->minutes();
    $this->postJson($confirm, ['preview_token' => $token])->assertUnprocessable()->assertJsonValidationErrors('preview_token');

    expect(RoomBookingRequest::count())->toBe(0);
});

test('a confirmed room is rechecked against a pending ordinary booking created after the preview', function () {
    $s = $this->executionScenario;
    $target = $s['registration'];
    $slot = ['date' => '2026-11-23', 'start_time' => '08:00', 'end_time' => '09:30'];
    $preview = route('admin.sidang-ta-execution.preview', $target);
    $confirm = route('admin.sidang-ta-execution.confirm', $target);
    $option = $this->actingAs($s['reviewer'])->postJson($preview, $slot)->assertOk()->json('options.0');
    $booking = RoomBookingRequest::create(['user_id' => $s['owner']->id, 'room_id' => $option['candidate']['room_id'],
        'type' => 'single', 'start_date' => $slot['date'], 'end_date' => $slot['date'],
        'start_time' => $slot['start_time'], 'end_time' => $slot['end_time'],
        'purpose' => 'Peminjaman biasa', 'participants' => 1, 'status' => 'pending']);
    $booking->occurrences()->create(['usage_date' => $slot['date'], 'start_time' => $slot['start_time'], 'end_time' => $slot['end_time']]);

    $this->postJson($confirm, ['preview_token' => $option['token']])->assertConflict();
    expect(RoomBookingRequest::count())->toBe(1)->and($target->roomSchedule()->exists())->toBeFalse();
    $next = $this->postJson($preview, $slot)->assertOk()->json('options.0');
    expect($next['candidate']['room_id'])->not->toBe($option['candidate']['room_id']);
    $this->postJson($confirm, ['preview_token' => $next['token']])->assertRedirect();
    expect($target->roomSchedule()->sole()->booking->status)->toBe('approved');
});
