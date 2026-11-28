<?php

use App\Enums\BookingSource;
use App\Enums\PaymentMethod;
use App\Enums\ReservationAction;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SyncEvent;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores']);
    $this->queen = RoomType::factory()->create(['name' => 'Deluxe Queen', 'base_rate' => 320000]);
    Sanctum::actingAs($this->clerk);
});

function apiLifecycleStay(array $attributes = [], array $room = []): Reservation
{
    $stay = Reservation::factory()
        ->for(Room::factory()->for(test()->queen)->create(['number' => '202', 'readiness' => RoomReadiness::Clean, ...$room]))
        ->for(Guest::factory()->create(['name' => 'Juan Cruz']))
        ->create(['check_in' => '2026-11-26', 'check_out' => '2026-11-29', 'source' => BookingSource::Direct, 'status' => ReservationStatus::Confirmed, ...$attributes]);
    $stay->postRoomCharge();

    return $stay;
}

test('a confirmed arrival checks in through the api', function () {
    $stay = apiLifecycleStay();

    $this->postJson("/api/v1/reservations/{$stay->id}/check-in")
        ->assertOk()
        ->assertJsonPath('data.id', $stay->id)
        ->assertJsonPath('data.status', 'checked_in')
        ->assertJsonPath('data.actions', [])
        ->assertJsonPath('data.check_out_blocked', 'A balance of ₱9,600.00 is still due.');

    expect($stay->fresh()->status)->toBe(ReservationStatus::CheckedIn)
        ->and(ActivityLog::pluck('description')->all())->toBe(['Mika Flores checked in Juan Cruz to room 202.']);
});

test('a blocked check-in returns the web message and changes nothing', function (array $attributes, array $room, string $message) {
    $stay = apiLifecycleStay($attributes, $room);

    $this->postJson("/api/v1/reservations/{$stay->id}/check-in")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reservation' => $message]);

    expect($stay->fresh()->status)->toBe($attributes['status'] ?? ReservationStatus::Confirmed)
        ->and(ActivityLog::count())->toBe(0);
})->with([
    'arrives later' => [['check_in' => '2026-11-27'], [], 'Arrives Nov 27, not on the business date.'],
    'room not ready' => [[], ['readiness' => RoomReadiness::Dirty], 'Room 202 is dirty. It must be clean or inspected first.'],
    'already checked in' => [['status' => ReservationStatus::CheckedIn], [], ReservationAction::CheckIn->rejection()],
]);

test('a paid-up stay checks out and leaves the room dirty', function () {
    $stay = apiLifecycleStay(['status' => ReservationStatus::CheckedIn]);
    $stay->folioEntries()->create(['type' => 'payment', 'amount' => 960000, 'method' => PaymentMethod::Cash, 'description' => 'Payment']);

    $this->postJson("/api/v1/reservations/{$stay->id}/check-out")
        ->assertOk()
        ->assertJsonPath('data.status', 'checked_out');

    expect($stay->room->fresh()->readiness)->toBe(RoomReadiness::Dirty)
        ->and(ActivityLog::pluck('description')->all())->toBe(['Mika Flores checked out Juan Cruz from room 202.']);
});

test('check-out is refused while a balance is due', function () {
    $stay = apiLifecycleStay(['status' => ReservationStatus::CheckedIn]);

    $this->postJson("/api/v1/reservations/{$stay->id}/check-out")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reservation' => 'A balance of ₱9,600.00 is still due.']);

    expect($stay->fresh()->status)->toBe(ReservationStatus::CheckedIn);
});

test('cancelling removes the room charge, logs it and syncs the channel', function () {
    $stay = apiLifecycleStay();
    Queue::fake();
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'k', 'enabled' => true]);
    $this->queen->updateQuietly(['listing_id' => 'SSP-DQ']);

    $this->postJson("/api/v1/reservations/{$stay->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.balance.amount', 0);

    expect(ActivityLog::pluck('description')->all())->toBe(['Mika Flores cancelled the reservation for Juan Cruz in room 202 (Nov 26 – Nov 29).'])
        ->and(SyncEvent::where('room_type_id', $this->queen->id)->count())->toBe(1);
});

test('a checked-in stay cannot be cancelled', function () {
    $stay = apiLifecycleStay(['status' => ReservationStatus::CheckedIn]);

    $this->postJson("/api/v1/reservations/{$stay->id}/cancel")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reservation');

    expect($stay->fresh()->status)->toBe(ReservationStatus::CheckedIn);
});

test('managers can run the stay lifecycle', function () {
    Sanctum::actingAs(User::factory()->create(['role' => Role::Manager]));
    $stay = apiLifecycleStay();

    $this->postJson("/api/v1/reservations/{$stay->id}/check-in")->assertOk();
});

test('housekeepers cannot run the stay lifecycle', function (string $action) {
    Sanctum::actingAs(User::factory()->create(['role' => Role::Housekeeper]));
    $stay = apiLifecycleStay();

    $this->postJson("/api/v1/reservations/{$stay->id}/{$action}")->assertForbidden()->assertJsonStructure(['message']);

    expect($stay->fresh()->status)->toBe(ReservationStatus::Confirmed);
})->with(['check-in', 'check-out', 'cancel']);
