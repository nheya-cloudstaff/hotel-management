<?php

use App\Enums\InventoryStatus;
use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\Property;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SyncEvent;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager']);
    $this->queen = RoomType::factory()->create(['name' => 'Deluxe Queen', 'base_rate' => 320000]);
    $this->suite = RoomType::factory()->create(['name' => 'Family Suite', 'base_rate' => 560000]);
    Sanctum::actingAs($this->manager);
});

function apiSettings(array $overrides = []): array
{
    return [
        'name' => 'Harborlight Bay Hotel',
        'location' => 'Clark, Pampanga',
        'timezone' => 'Asia/Manila',
        'currency' => 'PHP',
        'check_in_time' => '15:00',
        'checkout_time' => '11:00',
        'notify_new_bookings' => true,
        'notify_housekeeping_updates' => false,
        'notify_sync_exceptions' => true,
        ...$overrides,
    ];
}

test('rooms are listed with type, rate, readiness and inventory', function () {
    $room202 = Room::factory()->for($this->suite)->create(['number' => '202', 'readiness' => RoomReadiness::Dirty, 'inventory_status' => InventoryStatus::OutOfService]);
    Room::factory()->for($this->queen)->create(['number' => '101']);

    $this->getJson('/api/v1/rooms')
        ->assertOk()
        ->assertJsonPath('data.1', [
            'id' => $room202->id,
            'number' => '202',
            'room_type_id' => $this->suite->id,
            'room_type' => 'Family Suite',
            'base_rate' => ['amount' => 560000, 'formatted' => '₱5,600.00'],
            'readiness' => 'dirty',
            'inventory_status' => 'out_of_service',
        ])
        ->assertJsonPath('data.0.number', '101')
        ->assertJsonPath('meta.total', 2);
});

test('room types are listed by name with their base rate', function () {
    $this->getJson('/api/v1/room-types')
        ->assertOk()
        ->assertJsonPath('data', [
            ['id' => $this->queen->id, 'name' => 'Deluxe Queen', 'base_rate' => ['amount' => 320000, 'formatted' => '₱3,200.00']],
            ['id' => $this->suite->id, 'name' => 'Family Suite', 'base_rate' => ['amount' => 560000, 'formatted' => '₱5,600.00']],
        ]);
});

test('a rate change in centavos is saved, logged and pushed to the channel', function () {
    Queue::fake();
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'k', 'enabled' => true]);
    $this->queen->updateQuietly(['listing_id' => 'SSP-DQ']);

    $this->putJson("/api/v1/room-types/{$this->queen->id}/rate", ['base_rate' => 350050])
        ->assertOk()
        ->assertJsonPath('data.base_rate', ['amount' => 350050, 'formatted' => '₱3,500.50']);

    expect($this->queen->fresh()->base_rate)->toBe(350050)
        ->and(ActivityLog::pluck('description')->all())->toBe(['Hotel Manager changed the Deluxe Queen rate from ₱3,200.00 to ₱3,500.50.'])
        ->and(SyncEvent::where('room_type_id', $this->queen->id)->count())->toBe(1);
});

test('invalid rates are rejected', function (mixed $rate) {
    $this->putJson("/api/v1/room-types/{$this->queen->id}/rate", ['base_rate' => $rate])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('base_rate');

    expect($this->queen->fresh()->base_rate)->toBe(320000)->and(ActivityLog::count())->toBe(0);
})->with([
    'zero' => [0],
    'pesos with decimals' => [3500.5],
    'not a number' => ['abc'],
    'missing' => [null],
]);

test('the property settings can be read and updated', function () {
    $this->getJson('/api/v1/property')
        ->assertOk()
        ->assertJsonPath('data.timezone', 'Asia/Manila')
        ->assertJsonPath('data.business_date', '2026-11-26');

    $this->putJson('/api/v1/property', apiSettings(['business_date' => '2030-01-01']))
        ->assertOk()
        ->assertJsonPath('data', [...apiSettings(), 'business_date' => '2026-11-26']);

    expect(Property::current()->name)->toBe('Harborlight Bay Hotel')
        ->and(Property::current()->business_date->toDateString())->toBe('2026-11-26')
        ->and(ActivityLog::pluck('description')->all())->toBe(['Hotel Manager updated property settings.']);
});

test('invalid property settings are rejected', function (array $overrides, string $field) {
    $this->putJson('/api/v1/property', apiSettings($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(ActivityLog::count())->toBe(0);
})->with([
    'bad timezone' => [['timezone' => 'Mars/Olympus'], 'timezone'],
    'bad time' => [['check_in_time' => '25:00'], 'check_in_time'],
    'bad currency' => [['currency' => 'pesos'], 'currency'],
]);

test('only managers can use rooms, rates and settings through the api', function (Role $role, string $method, string $path) {
    Sanctum::actingAs(User::factory()->create(['role' => $role]));

    $this->json($method, str_replace('{type}', (string) $this->queen->id, $path), ['base_rate' => 100, ...apiSettings()])
        ->assertForbidden()
        ->assertJsonStructure(['message']);

    expect($this->queen->fresh()->base_rate)->toBe(320000)->and(ActivityLog::count())->toBe(0);
})->with(function () {
    $cases = [];
    foreach ([Role::Receptionist, Role::Housekeeper] as $role) {
        foreach ([['GET', '/api/v1/rooms'], ['GET', '/api/v1/room-types'], ['PUT', '/api/v1/room-types/{type}/rate'], ['GET', '/api/v1/property'], ['PUT', '/api/v1/property']] as [$method, $path]) {
            $cases["{$role->value} {$method} {$path}"] = [$role, $method, $path];
        }
    }

    return $cases;
});
