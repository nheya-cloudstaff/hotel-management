<?php

use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Models\WorkOrder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->actingAs(User::factory()->create(['role' => Role::Receptionist]));

    $this->r101 = Room::factory()->create(['number' => '101', 'readiness' => RoomReadiness::Clean]);
    $this->r102 = Room::factory()->create(['number' => '102', 'readiness' => RoomReadiness::Clean]);
    $this->r201 = Room::factory()->create(['number' => '201', 'readiness' => RoomReadiness::Dirty]);
    $this->r202 = Room::factory()->create(['number' => '202', 'readiness' => RoomReadiness::Inspected]);
    $this->r301 = Room::factory()->create(['number' => '301', 'readiness' => RoomReadiness::Cleaning]);
});

function overviewStay(Room $room, string $guest, string $in, string $out, ReservationStatus $status): Reservation
{
    return Reservation::factory()->for($room)->for(Guest::factory()->create(['name' => $guest]))->create([
        'check_in' => $in, 'check_out' => $out, 'status' => $status,
    ]);
}

test('KPIs summarise the business date', function () {
    overviewStay($this->r101, 'Maria Santos', '2026-11-25', '2026-11-28', ReservationStatus::CheckedIn);
    overviewStay($this->r201, 'Andrea Lim', '2026-11-24', '2026-11-26', ReservationStatus::CheckedIn);
    overviewStay($this->r102, 'Paolo Reyes', '2026-11-26', '2026-11-29', ReservationStatus::Confirmed);
    overviewStay($this->r301, 'Camille Tan', '2026-11-26', '2026-11-30', ReservationStatus::Confirmed);
    overviewStay($this->r202, 'Later Guest', '2026-11-27', '2026-11-28', ReservationStatus::Confirmed);
    overviewStay($this->r202, 'Cancelled Guest', '2026-11-26', '2026-11-27', ReservationStatus::Cancelled);
    overviewStay($this->r202, 'No Show', '2026-11-26', '2026-11-27', ReservationStatus::NoShow);
    WorkOrder::factory()->for($this->r202)->create(['out_of_service_from' => '2026-11-26', 'out_of_service_through' => '2026-11-26']);
    WorkOrder::factory()->for($this->r102)->create(['out_of_service_from' => '2026-11-20', 'out_of_service_through' => '2026-11-25']);

    $this->get('/overview')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('overview')
            ->has('calendar.rooms', 5)
            ->where('kpis', [
                'in_house' => 2,
                'sellable_rooms' => 4,
                'arrivals_due' => 2,
                'departures_due' => 1,
                'turnover' => 2,
            ]));
});

test('the front desk queue lists pending arrivals and departures', function () {
    $andrea = overviewStay($this->r201, 'Andrea Lim', '2026-11-24', '2026-11-26', ReservationStatus::CheckedIn);
    $paolo = overviewStay($this->r102, 'Paolo Reyes', '2026-11-26', '2026-11-29', ReservationStatus::Confirmed);
    overviewStay($this->r101, 'Already Out', '2026-11-24', '2026-11-26', ReservationStatus::CheckedOut);
    overviewStay($this->r202, 'Already In', '2026-11-26', '2026-11-28', ReservationStatus::CheckedIn);

    $this->get('/overview')
        ->assertInertia(fn (Assert $page) => $page->where('queue', [
            ['id' => $paolo->id, 'type' => 'arrival', 'guest' => 'Paolo Reyes', 'room' => '102'],
            ['id' => $andrea->id, 'type' => 'departure', 'guest' => 'Andrea Lim', 'room' => '201'],
        ]));
});

test('needs attention lists arrivals whose room is not ready', function () {
    overviewStay($this->r102, 'Paolo Reyes', '2026-11-26', '2026-11-29', ReservationStatus::Confirmed);
    overviewStay($this->r301, 'Camille Tan', '2026-11-26', '2026-11-30', ReservationStatus::Confirmed);
    overviewStay($this->r201, 'Tomorrow Guest', '2026-11-27', '2026-11-29', ReservationStatus::Confirmed);

    $this->get('/overview')
        ->assertInertia(fn (Assert $page) => $page->where('attention', [
            ['label' => 'Room 301 is cleaning — Camille Tan arrives today', 'href' => '/housekeeping'],
        ]));
});

test('an empty day has zero KPIs and empty lists', function () {
    $this->get('/overview')
        ->assertInertia(fn (Assert $page) => $page
            ->where('kpis', ['in_house' => 0, 'sellable_rooms' => 5, 'arrivals_due' => 0, 'departures_due' => 0, 'turnover' => 2])
            ->where('queue', [])
            ->where('attention', []));
});
