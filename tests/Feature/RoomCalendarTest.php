<?php

use App\Enums\BookingSource;
use App\Enums\InventoryStatus;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->actingAs(User::factory()->create(['role' => Role::Receptionist]));
});

function bookRoom(Room $room, string $guest, string $in, string $out, BookingSource $source, ReservationStatus $status): Reservation
{
    return Reservation::factory()->for($room)->for(Guest::factory()->create(['name' => $guest]))->create([
        'check_in' => $in, 'check_out' => $out, 'source' => $source, 'status' => $status,
    ]);
}

test('the calendar defaults to the week starting two days before the business date', function () {
    $this->get('/reservations')
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendar.days', ['2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27', '2026-11-28', '2026-11-29', '2026-11-30'])
            ->where('calendar.today', '2026-11-26')
            ->where('calendar.previous', '2026-11-17')
            ->where('calendar.next', '2026-12-01'));
});

test('the start parameter moves the calendar window', function () {
    $this->get('/reservations?start=2026-12-01')
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendar.days', ['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06', '2026-12-07'])
            ->where('calendar.previous', '2026-11-24')
            ->where('calendar.next', '2026-12-08'));
});

test('an invalid start parameter falls back to the default week', function (string $query) {
    $this->get("/reservations?{$query}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('calendar.days.0', '2026-11-24'));
})->with([
    'not a date' => ['start=not-a-date'],
    'array value' => ['start[]=2026-12-01'],
]);

test('rooms are listed by number with their type, including empty rooms', function () {
    $queen = RoomType::factory()->create(['name' => 'Deluxe Queen']);
    $suite = RoomType::factory()->create(['name' => 'Family Suite']);
    Room::factory()->for($suite)->create(['number' => '301']);
    Room::factory()->for($queen)->create(['number' => '101']);

    $this->get('/reservations')
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendar.rooms.0.number', '101')
            ->where('calendar.rooms.0.room_type', 'Deluxe Queen')
            ->where('calendar.rooms.0.bars', [])
            ->where('calendar.rooms.1.number', '301')
            ->where('calendar.rooms.1.room_type', 'Family Suite'));
});

test('reservation bars are clipped to the week and coloured by status then source', function () {
    $room = Room::factory()->create(['number' => '201']);
    $checkedIn = bookRoom($room, 'Andrea Lim', '2026-11-22', '2026-11-25', BookingSource::Direct, ReservationStatus::CheckedIn);
    $suitescape = bookRoom($room, 'Daniel Cruz', '2026-11-27', '2026-11-30', BookingSource::Suitescape, ReservationStatus::Confirmed);
    $walkIn = bookRoom($room, 'Paolo Reyes', '2026-11-30', '2026-12-03', BookingSource::WalkIn, ReservationStatus::Confirmed);

    $this->get('/reservations')
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendar.rooms.0.bars', [
                ['kind' => 'reservation', 'id' => $checkedIn->id, 'label' => 'Andrea Lim', 'start' => 0, 'span' => 1, 'tone' => 'checked_in', 'check_in' => '2026-11-22', 'check_out' => '2026-11-25', 'status' => 'checked_in'],
                ['kind' => 'reservation', 'id' => $suitescape->id, 'label' => 'Daniel Cruz', 'start' => 3, 'span' => 3, 'tone' => 'suitescape', 'check_in' => '2026-11-27', 'check_out' => '2026-11-30', 'status' => 'confirmed'],
                ['kind' => 'reservation', 'id' => $walkIn->id, 'label' => 'Paolo Reyes', 'start' => 6, 'span' => 1, 'tone' => 'direct', 'check_in' => '2026-11-30', 'check_out' => '2026-12-03', 'status' => 'confirmed'],
            ]));
});

test('cancelled, no-show and out-of-week bookings are not shown', function () {
    $room = Room::factory()->create();
    bookRoom($room, 'Cancelled Guest', '2026-11-25', '2026-11-27', BookingSource::Direct, ReservationStatus::Cancelled);
    bookRoom($room, 'No Show Guest', '2026-11-27', '2026-11-28', BookingSource::Direct, ReservationStatus::NoShow);
    bookRoom($room, 'Earlier Guest', '2026-11-20', '2026-11-24', BookingSource::Direct, ReservationStatus::CheckedOut);
    bookRoom($room, 'Later Guest', '2026-12-01', '2026-12-03', BookingSource::Direct, ReservationStatus::Confirmed);

    $this->get('/reservations')
        ->assertInertia(fn (Assert $page) => $page->where('calendar.rooms.0.bars', []));
});

test('an out-of-service room shows a bar from the business date to the end of the week', function () {
    Room::factory()->create(['inventory_status' => InventoryStatus::OutOfService]);

    $this->get('/reservations')
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendar.rooms.0.bars', [
                ['kind' => 'out_of_service', 'label' => 'Out of service', 'start' => 2, 'span' => 5, 'tone' => 'out_of_service'],
            ]));
});

test('out-of-service bars start at the week start for later weeks and are hidden for past weeks', function () {
    Room::factory()->create(['inventory_status' => InventoryStatus::OutOfService]);

    $this->get('/reservations?start=2026-12-01')
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendar.rooms.0.bars', [
                ['kind' => 'out_of_service', 'label' => 'Out of service', 'start' => 0, 'span' => 7, 'tone' => 'out_of_service'],
            ]));

    $this->get('/reservations?start=2026-11-10')
        ->assertInertia(fn (Assert $page) => $page->where('calendar.rooms.0.bars', []));
});

test('the overview page shows the same calendar', function () {
    Room::factory()->create(['number' => '101']);

    $this->get('/overview')
        ->assertInertia(fn (Assert $page) => $page
            ->component('overview')
            ->where('calendar.days.0', '2026-11-24')
            ->where('calendar.rooms.0.number', '101'));
});
