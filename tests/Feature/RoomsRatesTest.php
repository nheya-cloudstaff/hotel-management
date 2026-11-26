<?php

use App\Enums\InventoryStatus;
use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('manager sees rooms with type, rate, readiness and inventory', function () {
    $twin = RoomType::factory()->create(['name' => 'Premier Twin', 'base_rate' => 410000]);
    $queen = RoomType::factory()->create(['name' => 'Deluxe Queen', 'base_rate' => 320000]);
    Room::factory()->for($twin)->create(['number' => '201', 'readiness' => RoomReadiness::Inspected, 'inventory_status' => InventoryStatus::Sellable]);
    Room::factory()->for($queen)->create(['number' => '103', 'readiness' => RoomReadiness::Dirty, 'inventory_status' => InventoryStatus::OutOfService]);

    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->get('/rooms-rates')
        ->assertInertia(fn (Assert $page) => $page
            ->component('rooms-rates')
            ->where('rooms', [
                ['id' => Room::where('number', '103')->value('id'), 'number' => '103', 'room_type' => 'Deluxe Queen', 'base_rate' => 320000, 'readiness' => 'dirty', 'inventory_status' => 'out_of_service'],
                ['id' => Room::where('number', '201')->value('id'), 'number' => '201', 'room_type' => 'Premier Twin', 'base_rate' => 410000, 'readiness' => 'inspected', 'inventory_status' => 'sellable'],
            ])
            ->where('roomTypes', [
                ['id' => $queen->id, 'name' => 'Deluxe Queen', 'base_rate' => 320000],
                ['id' => $twin->id, 'name' => 'Premier Twin', 'base_rate' => 410000],
            ]));
});

test('manager can change a room type rate and the change is logged', function () {
    $queen = RoomType::factory()->create(['name' => 'Deluxe Queen', 'base_rate' => 320000]);
    $manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager']);

    $this->actingAs($manager)
        ->from('/rooms-rates')
        ->put("/room-types/{$queen->id}/rate", ['base_rate' => '3500.50'])
        ->assertRedirect('/rooms-rates')
        ->assertSessionHasNoErrors();

    expect($queen->fresh()->base_rate)->toBe(350050);
    expect(ActivityLog::where('user_id', $manager->id)->pluck('description')->all())
        ->toBe(['Hotel Manager changed the Deluxe Queen rate from ₱3,200.00 to ₱3,500.50.']);
});

test('invalid rates are rejected', function (mixed $rate) {
    $queen = RoomType::factory()->create(['base_rate' => 320000]);

    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->from('/rooms-rates')
        ->put("/room-types/{$queen->id}/rate", ['base_rate' => $rate])
        ->assertSessionHasErrors('base_rate');

    expect($queen->fresh()->base_rate)->toBe(320000)
        ->and(ActivityLog::count())->toBe(0);
})->with([
    'zero' => ['0'],
    'negative' => ['-100'],
    'text' => ['abc'],
    'three decimals' => ['3200.555'],
]);

test('only managers can change rates', function (Role $role) {
    $queen = RoomType::factory()->create(['base_rate' => 320000]);

    $this->actingAs(User::factory()->create(['role' => $role]))
        ->put("/room-types/{$queen->id}/rate", ['base_rate' => '1000'])
        ->assertForbidden();

    expect($queen->fresh()->base_rate)->toBe(320000);
})->with([Role::Receptionist, Role::Housekeeper]);

test('the seeder creates the room types and rooms from the mockup', function () {
    $this->seed();

    expect(RoomType::orderBy('name')->get(['name', 'base_rate'])->toArray())->toBe([
        ['name' => 'Deluxe Queen', 'base_rate' => 320000],
        ['name' => 'Family Suite', 'base_rate' => 560000],
        ['name' => 'Premier Twin', 'base_rate' => 410000],
    ]);

    $rooms = Room::with('roomType')->orderBy('number')->get()->map(fn (Room $room) => [
        $room->number, $room->roomType->name, $room->readiness->value, $room->inventory_status->value,
    ])->all();

    expect($rooms)->toBe([
        ['101', 'Deluxe Queen', 'clean', 'sellable'],
        ['102', 'Deluxe Queen', 'clean', 'sellable'],
        ['103', 'Deluxe Queen', 'dirty', 'out_of_service'],
        ['201', 'Premier Twin', 'clean', 'sellable'],
        ['202', 'Premier Twin', 'inspected', 'sellable'],
        ['301', 'Family Suite', 'cleaning', 'sellable'],
    ]);
});
