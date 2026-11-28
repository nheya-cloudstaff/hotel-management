<?php

use App\Enums\InventoryStatus;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SyncEvent;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager']);
    $this->queen = RoomType::factory()->create(['name' => 'Deluxe Queen']);
    $this->room = Room::factory()->for($this->queen)->create(['number' => '103']);
    Sanctum::actingAs($this->manager);
});

function apiWorkOrder(array $payload = []): array
{
    return ['room_id' => test()->room->id, 'description' => 'Aircon unit leaking', 'out_of_service_through' => '2026-11-28', ...$payload];
}

test('work orders are listed open first, newest first', function () {
    Carbon::setTestNow('2026-11-26 09:00');
    $closed = WorkOrder::factory()->for($this->room)->create(['description' => 'Loose door handle', 'closed_at' => '2026-11-26 10:00']);
    $older = WorkOrder::factory()->for($this->room)->create(['description' => 'Squeaky bed']);
    $open = WorkOrder::factory()->for($this->room)->create(['description' => 'Aircon unit leaking', 'out_of_service_from' => '2026-11-26', 'out_of_service_through' => '2026-11-28']);

    $this->getJson('/api/v1/work-orders')
        ->assertOk()
        ->assertJsonPath('data.0', [
            'id' => $open->id,
            'room_id' => $this->room->id,
            'room' => '103',
            'description' => 'Aircon unit leaking',
            'out_of_service_from' => '2026-11-26',
            'out_of_service_through' => '2026-11-28',
            'status' => 'open',
            'created_on' => '2026-11-26',
        ])
        ->assertJsonPath('data.1.id', $older->id)
        ->assertJsonPath('data.2.id', $closed->id)
        ->assertJsonPath('data.2.status', 'closed')
        ->assertJsonPath('meta.total', 3);
});

test('opening a work order with a date takes the room out of service and syncs the channel', function () {
    Queue::fake();
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'k', 'enabled' => true]);
    $this->queen->updateQuietly(['listing_id' => 'SSP-DQ']);

    $this->postJson('/api/v1/work-orders', apiWorkOrder())
        ->assertCreated()
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.out_of_service_from', '2026-11-26')
        ->assertJsonPath('data.out_of_service_through', '2026-11-28');

    expect($this->room->fresh()->inventory_status)->toBe(InventoryStatus::OutOfService)
        ->and(ActivityLog::pluck('description')->all())->toBe(['Hotel Manager opened a work order for room 103: Aircon unit leaking (out of service through Nov 28).'])
        ->and(SyncEvent::where('room_type_id', $this->queen->id)->count())->toBe(1);
});

test('a work order without a date leaves the room sellable', function () {
    $this->postJson('/api/v1/work-orders', apiWorkOrder(['out_of_service_through' => null]))
        ->assertCreated()
        ->assertJsonPath('data.out_of_service_from', null);

    expect($this->room->fresh()->inventory_status)->toBe(InventoryStatus::Sellable)
        ->and(ActivityLog::pluck('description')->all())->toBe(['Hotel Manager opened a work order for room 103: Aircon unit leaking.']);
});

test('invalid work orders are rejected with the web messages', function (Closure $payload, string $field, ?string $message) {
    $response = $this->postJson('/api/v1/work-orders', $payload())->assertUnprocessable();
    $message ? $response->assertJsonValidationErrors([$field => $message]) : $response->assertJsonValidationErrors($field);

    expect(WorkOrder::count())->toBe(0)->and(ActivityLog::count())->toBe(0);
})->with([
    'before the business date' => [fn () => apiWorkOrder(['out_of_service_through' => '2026-11-25']), 'out_of_service_through', 'The out-of-service date cannot be before the business date.'],
    'unknown room' => [fn () => apiWorkOrder(['room_id' => 999999]), 'room_id', null],
    'missing description' => [fn () => apiWorkOrder(['description' => '']), 'description', null],
    'booked nights' => [function () {
        Reservation::factory()->for(test()->room)->for(Guest::factory()->create(['name' => 'Maria Santos']))
            ->create(['check_in' => '2026-11-25', 'check_out' => '2026-11-27', 'status' => ReservationStatus::CheckedIn]);

        return apiWorkOrder();
    }, 'out_of_service_through', 'Room 103 is booked on those nights: Maria Santos (Nov 25 – Nov 27).'],
]);

test('clearing the repair closes the order and makes the room sellable', function () {
    $this->postJson('/api/v1/work-orders', apiWorkOrder())->assertCreated();
    $order = WorkOrder::sole();

    $this->postJson("/api/v1/work-orders/{$order->id}/clear")
        ->assertOk()
        ->assertJsonPath('data.id', $order->id)
        ->assertJsonPath('data.status', 'closed');

    expect($this->room->fresh()->inventory_status)->toBe(InventoryStatus::Sellable)
        ->and(ActivityLog::pluck('description')->last())->toBe('Hotel Manager cleared the repair on room 103: Aircon unit leaking.');
});

test('a closed work order cannot be cleared again', function () {
    $order = WorkOrder::factory()->for($this->room)->create(['closed_at' => now()]);

    $this->postJson("/api/v1/work-orders/{$order->id}/clear")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['work_order' => 'This work order is already closed.']);

    $this->postJson('/api/v1/work-orders/999999/clear')->assertNotFound();
});

test('only managers can use maintenance through the api', function (Role $role, string $method, string $path) {
    Sanctum::actingAs(User::factory()->create(['role' => $role]));
    $order = WorkOrder::factory()->for($this->room)->create();

    $this->json($method, str_replace('{id}', (string) $order->id, $path), apiWorkOrder())->assertForbidden()->assertJsonStructure(['message']);

    expect(WorkOrder::count())->toBe(1)->and($order->fresh()->closed_at)->toBeNull();
})->with([
    'receptionist list' => [Role::Receptionist, 'GET', '/api/v1/work-orders'],
    'receptionist open' => [Role::Receptionist, 'POST', '/api/v1/work-orders'],
    'receptionist clear' => [Role::Receptionist, 'POST', '/api/v1/work-orders/{id}/clear'],
    'housekeeper list' => [Role::Housekeeper, 'GET', '/api/v1/work-orders'],
    'housekeeper open' => [Role::Housekeeper, 'POST', '/api/v1/work-orders'],
    'housekeeper clear' => [Role::Housekeeper, 'POST', '/api/v1/work-orders/{id}/clear'],
]);
