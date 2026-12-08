<?php

use App\Models\RoomBookingHistory;
use App\Models\RoomBookingRequest;
use App\Models\User;
use Carbon\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TaRoomScenario;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-19 09:00:00', 'Asia/Jakarta'));
    $this->s = TaRoomScenario::make();
    Permission::findOrCreate('room_booking_review', 'web');
});

function roomEditActor(string $role = 'admin', bool $review = true): User
{
    $actor = User::factory()->create(['auth_source' => 'manual', 'status' => 'active']);
    $actor->assignRole(Role::findOrCreate($role, 'web'));
    if ($review) $actor->givePermissionTo('room_booking_review');
    return $actor;
}

function roomEditRecurring(array $scenario, User $owner, string $status = 'approved', string $purpose = 'Agenda berulang edit'): RoomBookingRequest
{
    $booking = RoomBookingRequest::create([
        'user_id' => $owner->id, 'room_id' => $scenario['rooms']['a']->id,
        'type' => 'recurring', 'purpose' => $purpose, 'participants' => 1, 'status' => $status,
        'booking_origin' => 'ordinary', 'start_date' => '2026-11-24', 'end_date' => '2026-11-26',
        'start_time' => '10:00', 'end_time' => '11:00',
    ]);
    foreach (['2026-11-24', '2026-11-26'] as $date) {
        $booking->occurrences()->create(['usage_date' => $date, 'start_time' => '10:00', 'end_time' => '11:00']);
    }
    return $booking;
}

afterEach(function () {
    $this->travelBack();
});

it('lets an admin edit all dates times and room for an approved recurring booking', function () {
    $admin = roomEditActor();
    $booking = roomEditRecurring($this->s, $this->s['owner']);
    $booking->occurrences()->create(['usage_date' => '2026-11-17', 'start_time' => '09:00', 'end_time' => '10:00']);

    $this->actingAs($admin)->get(route('admin.room-bookings.review'))->assertOk()
        ->assertSee(route('admin.room-bookings.show', $booking))->assertDontSee(route('admin.room-bookings.edit', $booking));
    $this->get(route('admin.room-bookings.show', $booking))->assertOk()
        ->assertSee(route('admin.room-bookings.edit', $booking));
    $this->get(route('admin.room-bookings.edit', $booking))->assertOk()
        ->assertSee('Perubahan tanggal, jam, dan ruangan berlaku untuk seluruh tanggal')
        ->assertSee('Cek Ketersediaan')->assertSee(route('admin.room-bookings.availability', $booking))
        ->assertSee('<input type="hidden" id="booking_mode"', false)
        ->assertDontSee('<select id="booking_mode"', false)
        ->assertSee('id="start_date" type="date"', false)
        ->assertSee('id="end_date" type="date"', false)
        ->assertSee('id="start_time_select"', false)
        ->assertSee('id="end_time_select"', false);

    $this->put(route('admin.room-bookings.update', $booking), [
        'booking_mode' => 'recurring', 'start_at' => '2026-12-01T13:00', 'end_at' => '2026-12-03T14:30',
        'weekdays' => ['2', '4'], 'room_id' => $this->s['rooms']['b']->id, 'purpose' => 'Agenda yang diperbarui',
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.room-bookings.show', $booking));
    $this->get(route('admin.room-bookings.show', $booking))->assertOk()
        ->assertSee('Peminjaman diedit')->assertSee($admin->name)->assertSee('Agenda yang diperbarui');

    $updated = $booking->fresh()->load('occurrences');
    expect($updated->room_id)->toBe($this->s['rooms']['b']->id)
        ->and($updated->start_date->toDateString())->toBe('2026-11-17')
        ->and($updated->end_date->toDateString())->toBe('2026-12-03')
        ->and($updated->start_time)->toStartWith('13:00')
        ->and($updated->end_time)->toStartWith('14:30')
        ->and($updated->occurrences->map(fn ($o) => [$o->usage_date->toDateString(), substr($o->start_time, 0, 5), substr($o->end_time, 0, 5)])->all())
            ->toBe([['2026-11-17', '09:00', '10:00'], ['2026-12-01', '13:00', '14:30'], ['2026-12-03', '13:00', '14:30']]);

    $history = RoomBookingHistory::where('request_id', $booking->id)->latest('id')->firstOrFail();
    expect($history->actor_id)->toBe($admin->id)
        ->and($history->before_data['room_id'])->toBe($this->s['rooms']['a']->id)
        ->and($history->before_data['purpose'])->toBe('Agenda berulang edit')
        ->and($history->after_data['purpose'])->toBe('Agenda yang diperbarui')
        ->and($history->after_data['room_id'])->toBe($this->s['rooms']['b']->id)
        ->and(count($history->before_data['occurrences']))->toBe(3)
        ->and(count($history->after_data['occurrences']))->toBe(3);
});

it('rejects edits with an occupied slot and leaves the booking and history unchanged', function () {
    $admin = roomEditActor();
    $booking = roomEditRecurring($this->s, $this->s['owner']);
    $other = RoomBookingRequest::create([
        'user_id' => $this->s['owner']->id, 'room_id' => $this->s['rooms']['b']->id,
        'type' => 'single', 'purpose' => 'Penggunaan lain', 'participants' => 1, 'status' => 'approved',
        'booking_origin' => 'ordinary', 'start_date' => '2026-12-01', 'end_date' => '2026-12-01',
        'start_time' => '13:30', 'end_time' => '14:00',
    ]);
    $other->occurrences()->create(['usage_date' => '2026-12-01', 'start_time' => '13:30', 'end_time' => '14:00']);
    $this->s['rooms']['lab']->update(['label' => 'LAB']);
    $this->s['rooms']['unknown']->update(['status' => 'Tidak Dapat Dipakai']);

    $this->actingAs($admin)->postJson(route('admin.room-bookings.availability', $booking), [
        'booking_mode' => 'recurring', 'start_at' => '2026-12-01T13:00', 'end_at' => '2026-12-03T14:30',
        'weekdays' => ['2', '4'],
    ])->assertOk()->assertJsonPath('rooms.0.id', $this->s['rooms']['a']->id)->assertJsonCount(1, 'rooms');

    $this->put(route('admin.room-bookings.update', $booking), [
        'booking_mode' => 'recurring', 'start_at' => '2026-12-01T13:00', 'end_at' => '2026-12-03T14:30',
        'weekdays' => ['2', '4'], 'room_id' => $this->s['rooms']['b']->id,
    ])->assertSessionHasErrors('availability');

    expect($booking->fresh()->room_id)->toBe($this->s['rooms']['a']->id)
        ->and($booking->occurrences()->count())->toBe(2)
        ->and(RoomBookingHistory::where('request_id', $booking->id)->count())->toBe(0);
});

it('keeps the recurring request type when its selected weekdays produce a single date', function () {
    $admin = roomEditActor();
    $booking = roomEditRecurring($this->s, $this->s['owner']);

    $this->actingAs($admin)->put(route('admin.room-bookings.update', $booking), [
        'booking_mode' => 'recurring', 'start_at' => '2026-12-01T13:00', 'end_at' => '2026-12-01T14:30',
        'weekdays' => ['2'], 'room_id' => $this->s['rooms']['b']->id,
    ])->assertSessionHasNoErrors();

    expect($booking->fresh()->type)->toBe('recurring')->and($booking->occurrences()->count())->toBe(1);
});

it('rejects an edit whose same-day start time has already passed', function () {
    $admin = roomEditActor();
    $booking = roomEditRecurring($this->s, $this->s['owner']);

    $this->actingAs($admin)->put(route('admin.room-bookings.update', $booking), [
        'booking_mode' => 'consecutive', 'start_at' => '2026-11-19T08:00', 'end_at' => '2026-11-19T09:00',
        'weekdays' => ['4'],
        'room_id' => $this->s['rooms']['b']->id,
    ])->assertSessionHasErrors('start_at');
});

it('enforces a one hour minimum and derives recurring mode from the saved request', function () {
    $admin = roomEditActor();
    $booking = roomEditRecurring($this->s, $this->s['owner']);

    $this->actingAs($admin)->postJson(route('admin.room-bookings.availability', $booking), [
        'booking_mode' => 'consecutive', 'start_at' => '2026-12-01T13:00', 'end_at' => '2026-12-01T13:30',
        'weekdays' => ['2'],
    ])->assertUnprocessable()->assertJsonValidationErrors('end_time');

    $this->put(route('admin.room-bookings.update', $booking), [
        'booking_mode' => 'consecutive', 'start_at' => '2026-12-01T13:00', 'end_at' => '2026-12-01T14:00',
        'weekdays' => ['2'], 'room_id' => $this->s['rooms']['b']->id,
    ])->assertSessionHasNoErrors();

    expect($booking->fresh()->type)->toBe('recurring')
        ->and($booking->occurrences()->pluck('usage_date')->map(fn ($date) => substr((string) $date, 0, 10))->all())->toBe(['2026-12-01']);
});

it('restricts editing to admin and superadmin roles and eligible ordinary bookings', function () {
    $booking = roomEditRecurring($this->s, $this->s['owner']);
    $reviewer = roomEditActor('Pelaksana');
    $this->actingAs($reviewer)->get(route('admin.room-bookings.edit', $booking))->assertForbidden();
    $this->put(route('admin.room-bookings.update', $booking), [])->assertForbidden();

    $admin = roomEditActor('admin', false);
    $this->actingAs($admin)->get(route('admin.room-bookings.edit', $booking))->assertForbidden();

    $adminWithReview = roomEditActor();
    $pending = roomEditRecurring($this->s, $this->s['owner'], 'pending', 'Pending edit denied');
    $this->actingAs($adminWithReview)->get(route('admin.room-bookings.edit', $pending))->assertStatus(422);

    $superadmin = roomEditActor('Akademik', false);
    $this->actingAs($superadmin)->get(route('admin.room-bookings.edit', $booking))->assertOk();
});

it('reapproves a rejected ordinary booking only with valid new dates and records both staff actions', function () {
    $requester = $this->s['owner'];
    $rejecter = roomEditActor();
    $editor = roomEditActor();
    $booking = roomEditRecurring($this->s, $requester, 'pending', 'Agenda lama');

    $this->actingAs($rejecter)->post(route('admin.room-bookings.decision', $booking), [
        'decision' => 'rejected', 'note' => 'Perlu jadwal baru.',
    ])->assertRedirect();
    $this->travelTo(Carbon::parse('2026-11-28 09:00:00', 'Asia/Jakarta'));
    $this->actingAs($editor)->get(route('admin.room-bookings.show', $booking))->assertOk()
        ->assertSee('Pengajuan ditolak')->assertSee('Edit dan Setujui Kembali')->assertSee($rejecter->name);
    $this->get(route('admin.room-bookings.edit', $booking))->assertOk()->assertSee('Simpan dan Setujui');

    $data = [
        'edit_action' => 'approve', 'purpose' => 'Agenda pengganti',
        'start_at' => '2026-12-01T13:00', 'end_at' => '2026-12-01T14:00',
        'weekdays' => ['2'], 'room_id' => $this->s['rooms']['b']->id,
    ];
    $this->postJson(route('admin.room-bookings.decision', $booking), ['decision' => 'approved'])->assertStatus(422);
    $blocker = roomEditRecurring($this->s, $requester);
    $blocker->update(['room_id' => $data['room_id']]);
    $blocker->occurrences()->create(['usage_date' => '2026-12-01', 'start_time' => '13:00', 'end_time' => '14:00']);
    $this->putJson(route('admin.room-bookings.update', $booking), $data)->assertUnprocessable()->assertJsonValidationErrors('availability');
    expect($booking->fresh()->status)->toBe('rejected')->and($booking->histories()->count())->toBe(1);
    $blocker->update(['status' => 'cancelled']);

    $this->put(route('admin.room-bookings.update', $booking), $data)
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.room-bookings.show', $booking));
    $this->putJson(route('admin.room-bookings.update', $booking), $data)->assertConflict();
    expect($booking->histories()->count())->toBe(2);
    $reopened = $booking->fresh();
    expect($reopened->status)->toBe('approved')->and($reopened->purpose)->toBe('Agenda pengganti')
        ->and($reopened->admin_note)->toBeNull()
        ->and($reopened->occurrences->map(fn ($date) => $date->usage_date->toDateString())->all())->toBe(['2026-12-01']);
    $this->get(route('admin.room-bookings.show', $booking))->assertOk()
        ->assertSee('Diedit dan disetujui kembali')->assertSee($editor->name)->assertSee($rejecter->name)
        ->assertSee('Perlu jadwal baru.');
    $this->actingAs($requester)->get(route('admin.room-bookings.show', $booking))->assertForbidden();
});
