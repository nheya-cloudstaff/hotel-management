<?php

use App\Enums\BookingSource;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Models\WorkOrder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores']);
    $this->actingAs($this->clerk);
});

function stay(array $attributes = [], array $room = []): Reservation
{
    return Reservation::factory()
        ->for(Room::factory()->for(RoomType::factory()->create(['name' => 'Deluxe Queen', 'base_rate' => 320000]))->create(['number' => '202', ...$room]))
        ->for(Guest::factory()->create(['name' => 'Juan Cruz']))
        ->create(['check_in' => '2026-11-26', 'check_out' => '2026-11-29', 'source' => BookingSource::Suitescape, ...$attributes]);
}

function activityFor(User $user): array
{
    return ActivityLog::where('user_id', $user->id)->pluck('description')->all();
}

test('the detail shows the stay, its folio balance and the allowed actions', function () {
    $reservation = stay();
    $reservation->postRoomCharge();

    $this->get("/reservations/{$reservation->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reservations')
            ->has('calendar')
            ->where('selected', [
                'id' => $reservation->id,
                'guest' => 'Juan Cruz',
                'room_id' => $reservation->room_id,
                'room' => '202',
                'room_type' => 'Deluxe Queen',
                'check_in' => '2026-11-26',
                'check_out' => '2026-11-29',
                'nights' => 3,
                'source' => 'suitescape',
                'status' => 'confirmed',
                'balance' => 960000,
                'actions' => ['check_in', 'edit', 'cancel'],
                'check_in_blocked' => null,
                'check_out_blocked' => null,
            ]));
});

test('the allowed actions depend on the status', function (ReservationStatus $status, array $actions) {
    $reservation = stay(['status' => $status]);

    $this->get("/reservations/{$reservation->id}")
        ->assertInertia(fn (Assert $page) => $page->where('selected.actions', $actions));
})->with([
    'checked in' => [ReservationStatus::CheckedIn, ['check_out']],
    'checked out' => [ReservationStatus::CheckedOut, []],
    'cancelled' => [ReservationStatus::Cancelled, []],
    'no-show' => [ReservationStatus::NoShow, []],
]);

test('a confirmed stay that cannot check in yet explains why', function (array $attributes, array $room, string $reason) {
    $reservation = stay($attributes, $room);

    $this->get("/reservations/{$reservation->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('selected.actions', ['edit', 'cancel'])
            ->where('selected.check_in_blocked', $reason));
})->with([
    'future arrival' => [['check_in' => '2026-11-27'], [], 'Arrives Nov 27, not on the business date.'],
    'dirty room' => [[], ['readiness' => RoomReadiness::Dirty], 'Room 202 is dirty. It must be clean or inspected first.'],
    'room being cleaned' => [[], ['readiness' => RoomReadiness::Cleaning], 'Room 202 is cleaning. It must be clean or inspected first.'],
]);

test('checking in a confirmed arrival in a ready room', function (RoomReadiness $readiness) {
    $reservation = stay(room: ['readiness' => $readiness]);

    $this->from("/reservations/{$reservation->id}")
        ->post("/reservations/{$reservation->id}/check-in")
        ->assertRedirect("/reservations/{$reservation->id}")
        ->assertSessionHasNoErrors();

    expect($reservation->fresh()->status)->toBe(ReservationStatus::CheckedIn)
        ->and(activityFor($this->clerk))->toBe(['Mika Flores checked in Juan Cruz to room 202.']);
})->with([RoomReadiness::Clean, RoomReadiness::Inspected]);

test('check-in is rejected when the stay is not eligible', function (array $attributes, array $room) {
    $reservation = stay($attributes, $room);

    $this->post("/reservations/{$reservation->id}/check-in")->assertSessionHasErrors('reservation');

    expect($reservation->fresh()->status)->toBe($attributes['status'] ?? ReservationStatus::Confirmed)
        ->and(activityFor($this->clerk))->toBe([]);
})->with([
    'already checked in' => [['status' => ReservationStatus::CheckedIn], []],
    'cancelled' => [['status' => ReservationStatus::Cancelled], []],
    'arrives tomorrow' => [['check_in' => '2026-11-27'], []],
    'arrived yesterday' => [['check_in' => '2026-11-25'], []],
    'dirty room' => [[], ['readiness' => RoomReadiness::Dirty]],
]);

test('checking out a checked-in stay marks the room dirty', function () {
    $reservation = stay(['status' => ReservationStatus::CheckedIn]);

    $this->post("/reservations/{$reservation->id}/check-out")->assertSessionHasNoErrors();

    expect($reservation->fresh()->status)->toBe(ReservationStatus::CheckedOut)
        ->and($reservation->room->fresh()->readiness)->toBe(RoomReadiness::Dirty)
        ->and(activityFor($this->clerk))->toBe(['Mika Flores checked out Juan Cruz from room 202.']);
});

test('check-out is rejected unless the stay is checked in', function (ReservationStatus $status) {
    $reservation = stay(['status' => $status]);

    $this->post("/reservations/{$reservation->id}/check-out")->assertSessionHasErrors('reservation');

    expect($reservation->fresh()->status)->toBe($status)
        ->and($reservation->room->fresh()->readiness)->toBe(RoomReadiness::Clean);
})->with([ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::Cancelled]);

test('cancelling a confirmed stay frees its nights', function () {
    $reservation = stay();

    $this->post("/reservations/{$reservation->id}/cancel")->assertSessionHasNoErrors();

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and(activityFor($this->clerk))->toBe(['Mika Flores cancelled the reservation for Juan Cruz in room 202 (Nov 26 – Nov 29).']);

    $this->post('/reservations', [
        'guest_name' => 'Ana Lopez', 'room_id' => $reservation->room_id,
        'check_in' => '2026-11-26', 'check_out' => '2026-11-29', 'source' => 'direct',
    ])->assertSessionHasNoErrors();
});

test('cancel is rejected after check-in', function (ReservationStatus $status) {
    $reservation = stay(['status' => $status]);

    $this->post("/reservations/{$reservation->id}/cancel")->assertSessionHasErrors('reservation');

    expect($reservation->fresh()->status)->toBe($status);
})->with([ReservationStatus::CheckedIn, ReservationStatus::CheckedOut, ReservationStatus::Cancelled]);

test('editing a confirmed stay changes its room and dates', function () {
    $reservation = stay();
    $other = Room::factory()->create(['number' => '301']);

    $this->put("/reservations/{$reservation->id}", [
        'room_id' => $other->id, 'check_in' => '2026-11-27', 'check_out' => '2026-11-30',
    ])->assertSessionHasNoErrors();

    $reservation->refresh();
    expect($reservation->room_id)->toBe($other->id)
        ->and($reservation->check_in->toDateString())->toBe('2026-11-27')
        ->and($reservation->check_out->toDateString())->toBe('2026-11-30')
        ->and(activityFor($this->clerk))->toBe(['Mika Flores changed the reservation for Juan Cruz to room 301 (Nov 27 – Nov 30).']);
});

test('a stay can be extended over its own nights', function () {
    $reservation = stay();

    $this->put("/reservations/{$reservation->id}", [
        'room_id' => $reservation->room_id, 'check_in' => '2026-11-26', 'check_out' => '2026-12-01',
    ])->assertSessionHasNoErrors();

    expect($reservation->fresh()->check_out->toDateString())->toBe('2026-12-01');
});

test('edits are re-validated with the availability rules', function (string $field, Closure $payload) {
    $reservation = stay();

    $this->put("/reservations/{$reservation->id}", $payload($reservation))->assertSessionHasErrors($field);

    expect($reservation->fresh()->check_out->toDateString())->toBe('2026-11-29');
})->with([
    'checkout before check-in' => ['check_out', fn (Reservation $r) => ['room_id' => $r->room_id, 'check_in' => '2026-11-26', 'check_out' => '2026-11-25']],
    'unknown room' => ['room_id', fn (Reservation $r) => ['room_id' => 999999, 'check_in' => '2026-11-26', 'check_out' => '2026-11-29']],
    'overlaps another stay' => ['room_id', function (Reservation $r) {
        Reservation::factory()->for($r->room)->create(['check_in' => '2026-11-29', 'check_out' => '2026-12-02']);

        return ['room_id' => $r->room_id, 'check_in' => '2026-11-26', 'check_out' => '2026-11-30'];
    }],
    'out-of-service room' => ['room_id', fn (Reservation $r) => [
        'room_id' => WorkOrder::factory()->create(['out_of_service_from' => '2026-11-26', 'out_of_service_through' => '2026-11-27'])->room_id,
        'check_in' => '2026-11-26', 'check_out' => '2026-11-29',
    ]],
]);

test('only confirmed stays can be edited', function (ReservationStatus $status) {
    $reservation = stay(['status' => $status]);

    $this->put("/reservations/{$reservation->id}", [
        'room_id' => $reservation->room_id, 'check_in' => '2026-11-26', 'check_out' => '2026-12-01',
    ])->assertSessionHasErrors('reservation');

    expect($reservation->fresh()->check_out->toDateString())->toBe('2026-11-29');
})->with([ReservationStatus::CheckedIn, ReservationStatus::CheckedOut, ReservationStatus::Cancelled]);

test('housekeepers cannot view or change reservations', function (string $method, string $suffix) {
    $reservation = stay();

    $this->actingAs(User::factory()->create(['role' => Role::Housekeeper]))
        ->{$method}("/reservations/{$reservation->id}{$suffix}")
        ->assertForbidden();

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed);
})->with([
    'view' => ['get', ''],
    'check in' => ['post', '/check-in'],
    'check out' => ['post', '/check-out'],
    'cancel' => ['post', '/cancel'],
    'edit' => ['put', ''],
]);
