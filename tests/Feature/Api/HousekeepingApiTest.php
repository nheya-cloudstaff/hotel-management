<?php

use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager']);
    $this->liza = User::factory()->create(['role' => Role::Housekeeper, 'name' => 'Liza Reyes']);
    $this->ben = User::factory()->create(['role' => Role::Housekeeper, 'name' => 'Ben Santos']);
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores']);

    $type = RoomType::factory()->create(['name' => 'Premier Twin']);
    $this->room101 = Room::factory()->for($type)->create(['number' => '101', 'readiness' => RoomReadiness::Dirty, 'housekeeper_id' => $this->liza->id]);
    $this->room202 = Room::factory()->for($type)->create(['number' => '202', 'readiness' => RoomReadiness::Cleaning, 'housekeeper_id' => $this->ben->id]);
    $this->room301 = Room::factory()->for($type)->create(['number' => '301', 'readiness' => RoomReadiness::Clean]);
});

test('managers see every room, what they can set, and who they can assign', function () {
    Sanctum::actingAs($this->manager);

    $this->getJson('/api/v1/housekeeping/rooms')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0', [
            'id' => $this->room101->id,
            'number' => '101',
            'room_type' => 'Premier Twin',
            'housekeeper' => ['id' => $this->liza->id, 'name' => 'Liza Reyes'],
            'readiness' => 'dirty',
            'next' => ['clean', 'cleaning', 'inspected'],
        ])
        ->assertJsonPath('data.2.housekeeper', null)
        ->assertJsonPath('housekeepers', [
            ['id' => $this->ben->id, 'name' => 'Ben Santos'],
            ['id' => $this->liza->id, 'name' => 'Liza Reyes'],
        ]);
});

test('receptionists see every room read-only', function () {
    Sanctum::actingAs($this->clerk);

    $this->getJson('/api/v1/housekeeping/rooms')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.next', [])
        ->assertJsonPath('housekeepers', []);
});

test('housekeepers see only their rooms with the next cleaning step', function () {
    Sanctum::actingAs($this->liza);

    $this->getJson('/api/v1/housekeeping/rooms')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', '101')
        ->assertJsonPath('data.0.next', ['cleaning']);
});

test('a housekeeper moves their room through cleaning to clean', function () {
    Sanctum::actingAs($this->liza);

    $this->putJson("/api/v1/rooms/{$this->room101->id}/readiness", ['readiness' => 'cleaning'])
        ->assertOk()
        ->assertJsonPath('data.readiness', 'cleaning')
        ->assertJsonPath('data.next', ['clean']);
    $this->putJson("/api/v1/rooms/{$this->room101->id}/readiness", ['readiness' => 'clean'])->assertOk();

    expect($this->room101->fresh()->readiness)->toBe(RoomReadiness::Clean)
        ->and(ActivityLog::pluck('description')->all())->toBe(['Room 101 marked cleaning by Liza Reyes.', 'Room 101 marked clean by Liza Reyes.']);
});

test('a disallowed readiness move returns the web message', function () {
    Sanctum::actingAs($this->liza);

    $this->putJson("/api/v1/rooms/{$this->room101->id}/readiness", ['readiness' => 'inspected'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['readiness' => 'Room 101 cannot be marked inspected while it is dirty.']);

    $this->putJson("/api/v1/rooms/{$this->room101->id}/readiness", ['readiness' => 'sparkling'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('readiness');

    expect($this->room101->fresh()->readiness)->toBe(RoomReadiness::Dirty)
        ->and(ActivityLog::count())->toBe(0);
});

test('the manager can set any readiness', function () {
    Sanctum::actingAs($this->manager);

    $this->putJson("/api/v1/rooms/{$this->room301->id}/readiness", ['readiness' => 'inspected'])->assertOk();

    expect(ActivityLog::pluck('description')->all())->toBe(['Room 301 marked inspected by Hotel Manager.']);
});

test('the manager assigns and unassigns rooms', function () {
    Sanctum::actingAs($this->manager);

    $this->putJson("/api/v1/rooms/{$this->room301->id}/housekeeper", ['housekeeper_id' => $this->liza->id])
        ->assertOk()
        ->assertJsonPath('data.housekeeper', ['id' => $this->liza->id, 'name' => 'Liza Reyes']);
    $this->putJson("/api/v1/rooms/{$this->room301->id}/housekeeper", ['housekeeper_id' => null])
        ->assertOk()
        ->assertJsonPath('data.housekeeper', null);

    expect(ActivityLog::pluck('description')->all())->toBe(['Hotel Manager assigned room 301 to Liza Reyes.', 'Hotel Manager unassigned room 301.']);
});

test('rooms can only be assigned to active housekeepers', function (Closure $user) {
    Sanctum::actingAs($this->manager);

    $this->putJson("/api/v1/rooms/{$this->room301->id}/housekeeper", ['housekeeper_id' => $user()->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['housekeeper_id' => 'Rooms can only be assigned to active housekeepers.']);

    expect($this->room301->fresh()->housekeeper_id)->toBeNull();
})->with([
    'receptionist' => [fn () => test()->clerk],
    'deactivated housekeeper' => [fn () => User::factory()->create(['role' => Role::Housekeeper, 'deactivated_at' => now()])],
]);

test('receptionists cannot change housekeeping', function (string $path, array $payload) {
    Sanctum::actingAs($this->clerk);

    $this->putJson(str_replace('{room}', (string) $this->room101->id, $path), $payload)->assertForbidden()->assertJsonStructure(['message']);

    expect($this->room101->fresh()->readiness)->toBe(RoomReadiness::Dirty);
})->with([
    'readiness' => ['/api/v1/rooms/{room}/readiness', ['readiness' => 'cleaning']],
    'assignment' => ['/api/v1/rooms/{room}/housekeeper', ['housekeeper_id' => null]],
]);

test('housekeepers cannot assign rooms or touch rooms that are not theirs', function () {
    Sanctum::actingAs($this->liza);

    $this->putJson("/api/v1/rooms/{$this->room101->id}/housekeeper", ['housekeeper_id' => null])->assertForbidden();
    $this->putJson("/api/v1/rooms/{$this->room202->id}/readiness", ['readiness' => 'clean'])->assertForbidden();
    $this->putJson("/api/v1/rooms/{$this->room301->id}/readiness", ['readiness' => 'dirty'])->assertForbidden();

    expect($this->room101->fresh()->housekeeper_id)->toBe($this->liza->id)
        ->and($this->room202->fresh()->readiness)->toBe(RoomReadiness::Cleaning);
});
