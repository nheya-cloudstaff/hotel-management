<?php

use App\Enums\InventoryStatus;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager']);
    $this->actingAs($this->manager);
    $this->room = Room::factory()->for(RoomType::factory()->create(['name' => 'Deluxe Queen']))->create(['number' => '103']);
});

function openOrder(array $payload = []): TestResponse
{
    return test()->post('/work-orders', [
        'room_id' => test()->room->id, 'description' => 'Aircon unit leaking', 'out_of_service_through' => '2026-11-28', ...$payload,
    ]);
}

function bookedStay(Room $room, string $guest, string $in, string $out, ReservationStatus $status = ReservationStatus::Confirmed): Reservation
{
    return Reservation::factory()->for($room)->for(Guest::factory()->create(['name' => $guest]))->create([
        'check_in' => $in, 'check_out' => $out, 'status' => $status,
    ]);
}

test('the maintenance page lists work orders and rooms', function () {
    Carbon::setTestNow('2026-11-26 09:00');
    $open = WorkOrder::factory()->for($this->room)->create(['description' => 'Aircon unit leaking', 'out_of_service_from' => '2026-11-26', 'out_of_service_through' => '2026-11-28']);
    $closed = WorkOrder::factory()->for($this->room)->create(['description' => 'Loose door handle', 'closed_at' => '2026-11-26 10:00']);

    $this->get('/maintenance')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('maintenance')
            ->where('work_orders', [
                ['id' => $open->id, 'room' => '103', 'description' => 'Aircon unit leaking', 'out_of_service_through' => '2026-11-28', 'status' => 'open', 'created_on' => '2026-11-26'],
                ['id' => $closed->id, 'room' => '103', 'description' => 'Loose door handle', 'out_of_service_through' => null, 'status' => 'closed', 'created_on' => '2026-11-26'],
            ])
            ->where('rooms', [['id' => $this->room->id, 'number' => '103', 'room_type' => 'Deluxe Queen']]));
});

test('opening a work order with a date takes the room out of service from the business date', function () {
    openOrder()->assertSessionHasNoErrors();

    $order = WorkOrder::sole();
    expect($order->room_id)->toBe($this->room->id)
        ->and($order->description)->toBe('Aircon unit leaking')
        ->and($order->out_of_service_from->toDateString())->toBe('2026-11-26')
        ->and($order->out_of_service_through->toDateString())->toBe('2026-11-28')
        ->and($order->closed_at)->toBeNull()
        ->and($this->room->fresh()->inventory_status)->toBe(InventoryStatus::OutOfService)
        ->and(ActivityLog::pluck('description')->all())
        ->toBe(['Hotel Manager opened a work order for room 103: Aircon unit leaking (out of service through Nov 28).']);
});

test('a work order without a date leaves the room sellable', function () {
    openOrder(['out_of_service_through' => null])->assertSessionHasNoErrors();

    expect(WorkOrder::sole()->out_of_service_from)->toBeNull()
        ->and($this->room->fresh()->inventory_status)->toBe(InventoryStatus::Sellable)
        ->and(ActivityLog::pluck('description')->all())->toBe(['Hotel Manager opened a work order for room 103: Aircon unit leaking.']);
});

test('invalid work orders are rejected', function (array $payload, string $field) {
    openOrder($payload)->assertSessionHasErrors($field);

    expect(WorkOrder::count())->toBe(0);
})->with([
    'missing description' => [['description' => ''], 'description'],
    'unknown room' => [['room_id' => 999999], 'room_id'],
    'date before the business date' => [['out_of_service_through' => '2026-11-25'], 'out_of_service_through'],
    'not a date' => [['out_of_service_through' => 'soon'], 'out_of_service_through'],
]);

test('a work order cannot take booked nights out of service and lists the conflicts', function () {
    bookedStay($this->room, 'Maria Santos', '2026-11-25', '2026-11-27', ReservationStatus::CheckedIn);
    bookedStay($this->room, 'Daniel Cruz', '2026-11-28', '2026-11-30');
    bookedStay($this->room, 'Later Guest', '2026-11-29', '2026-12-01');
    bookedStay($this->room, 'Cancelled Guest', '2026-11-27', '2026-11-28', ReservationStatus::Cancelled);

    openOrder()->assertSessionHasErrors([
        'out_of_service_through' => 'Room 103 is booked on those nights: Maria Santos (Nov 25 – Nov 27), Daniel Cruz (Nov 28 – Nov 30).',
    ]);

    expect(WorkOrder::count())->toBe(0)
        ->and($this->room->fresh()->inventory_status)->toBe(InventoryStatus::Sellable);
});

test('nights inside the out-of-service period cannot be booked, later nights can', function () {
    openOrder();
    $booking = ['guest_name' => 'Juan Cruz', 'room_id' => $this->room->id, 'source' => 'direct'];

    $this->post('/reservations', [...$booking, 'check_in' => '2026-11-28', 'check_out' => '2026-11-30'])
        ->assertSessionHasErrors(['room_id' => 'Room 103 is out of service for some of those nights.']);

    $this->post('/reservations', [...$booking, 'check_in' => '2026-11-29', 'check_out' => '2026-12-01'])
        ->assertSessionHasNoErrors();
});

test('a stay cannot be edited into the out-of-service period', function () {
    $stay = bookedStay($this->room, 'Juan Cruz', '2026-11-29', '2026-12-01');
    openOrder();

    $this->put("/reservations/{$stay->id}", ['room_id' => $this->room->id, 'check_in' => '2026-11-28', 'check_out' => '2026-12-01'])
        ->assertSessionHasErrors('room_id');
});

test('the calendar shows the out-of-service period', function () {
    openOrder();

    $this->get('/reservations')
        ->assertInertia(fn (Assert $page) => $page->where('calendar.rooms.0.bars', [
            ['kind' => 'out_of_service', 'label' => 'Out of service', 'start' => 2, 'span' => 3, 'tone' => 'out_of_service'],
        ]));

    $this->get('/reservations?start=2026-11-28')
        ->assertInertia(fn (Assert $page) => $page->where('calendar.rooms.0.bars.0.start', 0)->where('calendar.rooms.0.bars.0.span', 1));

    $this->get('/reservations?start=2026-12-01')
        ->assertInertia(fn (Assert $page) => $page->where('calendar.rooms.0.bars', []));
});

test('clearing the repair closes the order and makes the room sellable', function () {
    Carbon::setTestNow('2026-11-26 16:00');
    openOrder();
    $order = WorkOrder::sole();

    $this->post("/work-orders/{$order->id}/clear")->assertSessionHasNoErrors();

    expect($order->fresh()->closed_at)->not->toBeNull()
        ->and($this->room->fresh()->inventory_status)->toBe(InventoryStatus::Sellable)
        ->and(ActivityLog::pluck('description')->last())->toBe('Hotel Manager cleared the repair on room 103: Aircon unit leaking.');

    $this->post('/reservations', ['guest_name' => 'Juan Cruz', 'room_id' => $this->room->id, 'source' => 'direct', 'check_in' => '2026-11-27', 'check_out' => '2026-11-28'])
        ->assertSessionHasNoErrors();
});

test('the room stays out of service while another open order covers it', function () {
    openOrder();
    openOrder(['description' => 'Broken window', 'out_of_service_through' => '2026-11-30']);
    $first = WorkOrder::where('description', 'Aircon unit leaking')->sole();

    $this->post("/work-orders/{$first->id}/clear")->assertSessionHasNoErrors();

    expect($this->room->fresh()->inventory_status)->toBe(InventoryStatus::OutOfService);
});

test('a closed work order cannot be cleared again', function () {
    $order = WorkOrder::factory()->for($this->room)->create(['closed_at' => '2026-11-26 10:00']);

    $this->post("/work-orders/{$order->id}/clear")->assertSessionHasErrors('work_order');
});

test('only managers can use maintenance', function (Role $role, string $method, string $path) {
    $order = WorkOrder::factory()->for($this->room)->create();

    $this->actingAs(User::factory()->create(['role' => $role]))
        ->{$method}(str_replace('{id}', (string) $order->id, $path), ['room_id' => $this->room->id, 'description' => 'x'])
        ->assertForbidden();

    expect(WorkOrder::count())->toBe(1)->and($order->fresh()->closed_at)->toBeNull();
})->with(function () {
    foreach ([Role::Receptionist, Role::Housekeeper] as $role) {
        yield "{$role->value} list" => [$role, 'get', '/maintenance'];
        yield "{$role->value} open" => [$role, 'post', '/work-orders'];
        yield "{$role->value} clear" => [$role, 'post', '/work-orders/{id}/clear'];
    }
});

test('the seeder opens a work order for room 103', function () {
    Room::query()->delete();
    RoomType::query()->delete();
    User::query()->delete();
    Carbon::setTestNow(Carbon::parse('2026-11-26 10:00', 'Asia/Manila'));

    $this->seed();

    $order = WorkOrder::with('room')->sole();
    expect($order->room->number)->toBe('103')
        ->and($order->out_of_service_from->toDateString())->toBe('2026-11-26')
        ->and($order->out_of_service_through->toDateString())->toBe('2026-11-28')
        ->and($order->room->inventory_status)->toBe(InventoryStatus::OutOfService);
});
