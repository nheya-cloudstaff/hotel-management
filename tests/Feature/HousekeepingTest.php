<?php

use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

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

function activity(): array
{
    return ActivityLog::pluck('description')->all();
}

test('the manager sees every room with its housekeeper and can set any readiness', function () {
    $this->actingAs($this->manager)
        ->get('/housekeeping')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('housekeeping')
            ->where('can_assign', true)
            ->where('housekeepers', [
                ['id' => $this->ben->id, 'name' => 'Ben Santos'],
                ['id' => $this->liza->id, 'name' => 'Liza Reyes'],
            ])
            ->where('rooms', [
                ['id' => $this->room101->id, 'number' => '101', 'room_type' => 'Premier Twin', 'housekeeper' => ['id' => $this->liza->id, 'name' => 'Liza Reyes'], 'readiness' => 'dirty', 'next' => ['clean', 'cleaning', 'inspected']],
                ['id' => $this->room202->id, 'number' => '202', 'room_type' => 'Premier Twin', 'housekeeper' => ['id' => $this->ben->id, 'name' => 'Ben Santos'], 'readiness' => 'cleaning', 'next' => ['clean', 'dirty', 'inspected']],
                ['id' => $this->room301->id, 'number' => '301', 'room_type' => 'Premier Twin', 'housekeeper' => null, 'readiness' => 'clean', 'next' => ['dirty', 'cleaning', 'inspected']],
            ]));
});

test('receptionists see every room read-only', function () {
    $this->actingAs($this->clerk)
        ->get('/housekeeping')
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_assign', false)
            ->where('housekeepers', [])
            ->has('rooms', 3)
            ->where('rooms.0.next', [])
            ->where('rooms.1.next', [])
            ->where('rooms.2.next', []));
});

test('housekeepers see only their rooms with the next cleaning step', function () {
    $this->actingAs($this->liza)
        ->get('/housekeeping')
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_assign', false)
            ->has('rooms', 1)
            ->where('rooms.0.number', '101')
            ->where('rooms.0.next', ['cleaning']));

    $this->actingAs($this->ben)
        ->get('/housekeeping')
        ->assertInertia(fn (Assert $page) => $page->where('rooms.0.number', '202')->where('rooms.0.next', ['clean']));
});

test('a housekeeper moves their room through cleaning to clean', function () {
    Carbon::setTestNow('2026-11-26 10:00');

    $this->actingAs($this->liza)->put("/rooms/{$this->room101->id}/readiness", ['readiness' => 'cleaning'])->assertSessionHasNoErrors();
    $this->actingAs($this->liza)->put("/rooms/{$this->room101->id}/readiness", ['readiness' => 'clean'])->assertSessionHasNoErrors();

    expect($this->room101->fresh()->readiness)->toBe(RoomReadiness::Clean)
        ->and(activity())->toBe(['Room 101 marked cleaning by Liza Reyes.', 'Room 101 marked clean by Liza Reyes.']);
});

test('housekeepers cannot skip steps or inspect', function (RoomReadiness $from, string $to) {
    $this->room101->update(['readiness' => $from]);

    $this->actingAs($this->liza)
        ->put("/rooms/{$this->room101->id}/readiness", ['readiness' => $to])
        ->assertSessionHasErrors('readiness');

    expect($this->room101->fresh()->readiness)->toBe($from)
        ->and(activity())->toBe([]);
})->with([
    'dirty to clean' => [RoomReadiness::Dirty, 'clean'],
    'dirty to inspected' => [RoomReadiness::Dirty, 'inspected'],
    'clean to inspected' => [RoomReadiness::Clean, 'inspected'],
    'clean back to dirty' => [RoomReadiness::Clean, 'dirty'],
    'same state' => [RoomReadiness::Dirty, 'dirty'],
    'unknown value' => [RoomReadiness::Dirty, 'sparkling'],
]);

test('housekeepers cannot update rooms assigned to someone else or unassigned rooms', function (string $room) {
    $this->actingAs($this->liza)
        ->put("/rooms/{$this->{$room}->id}/readiness", ['readiness' => 'clean'])
        ->assertForbidden();

    expect(activity())->toBe([]);
})->with(['room202', 'room301']);

test('receptionists cannot update readiness', function () {
    $this->actingAs($this->clerk)
        ->put("/rooms/{$this->room101->id}/readiness", ['readiness' => 'cleaning'])
        ->assertForbidden();

    expect($this->room101->fresh()->readiness)->toBe(RoomReadiness::Dirty);
});

test('the manager can mark a room inspected', function () {
    $this->actingAs($this->manager)
        ->put("/rooms/{$this->room301->id}/readiness", ['readiness' => 'inspected'])
        ->assertSessionHasNoErrors();

    expect($this->room301->fresh()->readiness)->toBe(RoomReadiness::Inspected)
        ->and(activity())->toBe(['Room 301 marked inspected by Hotel Manager.']);
});

test('the manager assigns and unassigns rooms', function () {
    $this->actingAs($this->manager)
        ->put("/rooms/{$this->room301->id}/housekeeper", ['housekeeper_id' => $this->liza->id])
        ->assertSessionHasNoErrors();

    expect($this->room301->fresh()->housekeeper_id)->toBe($this->liza->id);

    $this->actingAs($this->manager)
        ->put("/rooms/{$this->room301->id}/housekeeper", ['housekeeper_id' => null])
        ->assertSessionHasNoErrors();

    expect($this->room301->fresh()->housekeeper_id)->toBeNull()
        ->and(activity())->toBe(['Hotel Manager assigned room 301 to Liza Reyes.', 'Hotel Manager unassigned room 301.']);
});

test('rooms can only be assigned to housekeepers', function (string $user) {
    $this->actingAs($this->manager)
        ->put("/rooms/{$this->room301->id}/housekeeper", ['housekeeper_id' => $this->{$user}->id])
        ->assertSessionHasErrors('housekeeper_id');

    expect($this->room301->fresh()->housekeeper_id)->toBeNull();
})->with(['clerk', 'manager']);

test('only the manager can assign rooms', function (string $user) {
    $this->actingAs($this->{$user})
        ->put("/rooms/{$this->room301->id}/housekeeper", ['housekeeper_id' => $this->liza->id])
        ->assertForbidden();

    expect($this->room301->fresh()->housekeeper_id)->toBeNull();
})->with(['clerk', 'liza']);

test('the seeder assigns every room to Liza Reyes', function () {
    Room::query()->delete();
    RoomType::query()->delete();
    User::query()->delete();

    $this->seed();

    $liza = User::where('email', 'housekeeping@harborlight.test')->sole();
    expect(Room::count())->toBe(6)
        ->and(Room::where('housekeeper_id', $liza->id)->count())->toBe(6);
});
