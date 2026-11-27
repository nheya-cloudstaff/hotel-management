<?php

use App\Enums\BookingSource;
use App\Enums\InventoryStatus;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function receptionist(): User
{
    return User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores']);
}

function bookingFor(Room $room, array $overrides = []): array
{
    return array_merge([
        'guest_name' => 'Juan Cruz',
        'room_id' => $room->id,
        'check_in' => '2026-11-27',
        'check_out' => '2026-11-29',
        'source' => 'direct',
    ], $overrides);
}

test('receptionist sees all reservations sorted by check-in with room options', function () {
    $queen = RoomType::factory()->create(['name' => 'Deluxe Queen']);
    $room101 = Room::factory()->for($queen)->create(['number' => '101']);
    $room102 = Room::factory()->for($queen)->create(['number' => '102']);
    $later = Reservation::factory()->for($room101)->for(Guest::factory()->create(['name' => 'Paolo Reyes']))->create([
        'check_in' => '2026-11-26', 'check_out' => '2026-11-29', 'source' => BookingSource::WalkIn, 'status' => ReservationStatus::Confirmed,
    ]);
    $earlier = Reservation::factory()->for($room102)->for(Guest::factory()->create(['name' => 'Andrea Lim']))->create([
        'check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'source' => BookingSource::Direct, 'status' => ReservationStatus::CheckedIn,
    ]);

    $this->actingAs(receptionist())
        ->get('/reservations')
        ->assertInertia(fn (Assert $page) => $page
            ->component('reservations')
            ->where('reservations', [
                ['id' => $earlier->id, 'guest' => 'Andrea Lim', 'source' => 'direct', 'room' => '102', 'check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'status' => 'checked_in'],
                ['id' => $later->id, 'guest' => 'Paolo Reyes', 'source' => 'walk_in', 'room' => '101', 'check_in' => '2026-11-26', 'check_out' => '2026-11-29', 'status' => 'confirmed'],
            ])
            ->where('rooms', [
                ['id' => $room101->id, 'number' => '101', 'room_type' => 'Deluxe Queen'],
                ['id' => $room102->id, 'number' => '102', 'room_type' => 'Deluxe Queen'],
            ]));
});

test('creating a reservation adds a guest, a confirmed booking and an activity entry', function () {
    $room = Room::factory()->create(['number' => '202']);
    $user = receptionist();

    $this->actingAs($user)
        ->from('/reservations')
        ->post('/reservations', bookingFor($room))
        ->assertRedirect('/reservations')
        ->assertSessionHasNoErrors();

    $reservation = Reservation::sole();
    expect($reservation->guest->name)->toBe('Juan Cruz')
        ->and($reservation->room_id)->toBe($room->id)
        ->and($reservation->check_in->toDateString())->toBe('2026-11-27')
        ->and($reservation->check_out->toDateString())->toBe('2026-11-29')
        ->and($reservation->source)->toBe(BookingSource::Direct)
        ->and($reservation->status)->toBe(ReservationStatus::Confirmed);

    expect(ActivityLog::where('user_id', $user->id)->pluck('description')->all())
        ->toBe(['Mika Flores created a reservation for Juan Cruz in room 202 (Nov 27 – Nov 29).']);
});

test('an existing guest with the same name is reused', function () {
    $guest = Guest::factory()->create(['name' => 'Juan Cruz']);
    $room = Room::factory()->create();

    $this->actingAs(receptionist())->post('/reservations', bookingFor($room, ['guest_name' => 'juan cruz']));

    expect(Guest::count())->toBe(1)
        ->and(Reservation::sole()->guest_id)->toBe($guest->id);
});

test('invalid reservations are rejected', function (array $overrides, string $field) {
    $room = Room::factory()->create();

    $this->actingAs(receptionist())
        ->post('/reservations', bookingFor($room, $overrides))
        ->assertSessionHasErrors($field);

    expect(Reservation::count())->toBe(0)
        ->and(Guest::count())->toBe(0);
})->with([
    'missing guest' => [['guest_name' => ''], 'guest_name'],
    'missing check-in' => [['check_in' => ''], 'check_in'],
    'checkout same day' => [['check_out' => '2026-11-27'], 'check_out'],
    'checkout before check-in' => [['check_out' => '2026-11-26'], 'check_out'],
    'unknown source' => [['source' => 'fax'], 'source'],
    'unknown room' => [['room_id' => 999999], 'room_id'],
]);

test('overlapping stays in the same room are rejected', function (string $checkIn, string $checkOut) {
    $room = Room::factory()->create();
    Reservation::factory()->for($room)->create(['check_in' => '2026-11-27', 'check_out' => '2026-11-30']);

    $this->actingAs(receptionist())
        ->post('/reservations', bookingFor($room, ['check_in' => $checkIn, 'check_out' => $checkOut]))
        ->assertSessionHasErrors('room_id');

    expect(Reservation::count())->toBe(1);
})->with([
    'same nights' => ['2026-11-27', '2026-11-30'],
    'overlaps the start' => ['2026-11-25', '2026-11-28'],
    'overlaps the end' => ['2026-11-29', '2026-12-02'],
    'inside' => ['2026-11-28', '2026-11-29'],
    'surrounds' => ['2026-11-26', '2026-12-01'],
]);

test('back-to-back stays are allowed', function (string $checkIn, string $checkOut) {
    $room = Room::factory()->create();
    Reservation::factory()->for($room)->create(['check_in' => '2026-11-27', 'check_out' => '2026-11-30']);

    $this->actingAs(receptionist())
        ->post('/reservations', bookingFor($room, ['check_in' => $checkIn, 'check_out' => $checkOut]))
        ->assertSessionHasNoErrors();

    expect(Reservation::count())->toBe(2);
})->with([
    'arrives on the checkout day' => ['2026-11-30', '2026-12-02'],
    'leaves on the check-in day' => ['2026-11-25', '2026-11-27'],
]);

test('cancelled and no-show bookings do not block the room', function (ReservationStatus $status) {
    $room = Room::factory()->create();
    Reservation::factory()->for($room)->create(['check_in' => '2026-11-27', 'check_out' => '2026-11-30', 'status' => $status]);

    $this->actingAs(receptionist())
        ->post('/reservations', bookingFor($room))
        ->assertSessionHasNoErrors();

    expect(Reservation::count())->toBe(2);
})->with([ReservationStatus::Cancelled, ReservationStatus::NoShow]);

test('an out-of-service room cannot be booked', function () {
    $room = Room::factory()->create(['inventory_status' => InventoryStatus::OutOfService]);
    WorkOrder::factory()->for($room)->create(['out_of_service_from' => '2026-11-26', 'out_of_service_through' => '2026-11-27']);

    $this->actingAs(receptionist())
        ->post('/reservations', bookingFor($room))
        ->assertSessionHasErrors('room_id');

    expect(Reservation::count())->toBe(0);
});

test('housekeepers cannot create reservations', function () {
    $room = Room::factory()->create();

    $this->actingAs(User::factory()->create(['role' => Role::Housekeeper]))
        ->post('/reservations', bookingFor($room))
        ->assertForbidden();

    expect(Reservation::count())->toBe(0);
});

test('the seeder creates the sample reservations around the business date', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-26 10:00', 'Asia/Manila'));

    $this->seed();

    $rows = Reservation::with(['guest', 'room'])->orderBy('id')->get()->map(fn (Reservation $r) => [
        $r->guest->name, $r->room->number, $r->check_in->toDateString(), $r->check_out->toDateString(), $r->source->value, $r->status->value,
    ])->all();

    expect($rows)->toBe([
        ['Maria Santos', '101', '2026-11-25', '2026-11-28', 'suitescape', 'checked_in'],
        ['Paolo Reyes', '102', '2026-11-26', '2026-11-29', 'walk_in', 'confirmed'],
        ['Andrea Lim', '201', '2026-11-24', '2026-11-26', 'direct', 'checked_in'],
        ['Daniel Cruz', '201', '2026-11-27', '2026-11-30', 'suitescape', 'confirmed'],
        ['Camille Tan', '301', '2026-11-26', '2026-11-30', 'direct', 'confirmed'],
    ]);
});
