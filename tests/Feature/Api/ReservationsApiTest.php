<?php

use App\Enums\BookingSource;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\FolioEntry;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SyncEvent;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores']);
    $this->queen = RoomType::factory()->create(['name' => 'Deluxe Queen', 'base_rate' => 320000]);
    $this->room201 = Room::factory()->for($this->queen)->create(['number' => '201']);
    $this->room202 = Room::factory()->for($this->queen)->create(['number' => '202']);
    Sanctum::actingAs($this->clerk);
});

function apiStay(Room $room, string $guest, array $attributes = []): Reservation
{
    return Reservation::factory()->for($room)->for(Guest::firstOrCreate(['name' => $guest]))
        ->create(['check_in' => '2026-11-26', 'check_out' => '2026-11-29', 'source' => BookingSource::Direct, 'status' => ReservationStatus::Confirmed, ...$attributes]);
}

function apiBooking(Room $room, array $overrides = []): array
{
    return ['guest_name' => 'Juan Cruz', 'room_id' => $room->id, 'check_in' => '2026-11-27', 'check_out' => '2026-11-29', 'source' => 'direct', ...$overrides];
}

test('reservations are listed page by page', function () {
    $later = apiStay($this->room201, 'Paolo Reyes', ['check_in' => '2026-11-28', 'check_out' => '2026-11-30', 'source' => BookingSource::WalkIn]);
    $earlier = apiStay($this->room202, 'Andrea Lim', ['check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'status' => ReservationStatus::CheckedOut]);

    $this->getJson('/api/v1/reservations')
        ->assertOk()
        ->assertJsonPath('data.0', [
            'id' => $earlier->id,
            'guest_id' => $earlier->guest_id,
            'guest' => 'Andrea Lim',
            'room_id' => $this->room202->id,
            'room' => '202',
            'room_type' => 'Deluxe Queen',
            'check_in' => '2026-11-24',
            'check_out' => '2026-11-26',
            'nights' => 2,
            'source' => 'direct',
            'status' => 'checked_out',
        ])
        ->assertJsonPath('data.1.id', $later->id)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonStructure(['links' => ['first', 'last', 'prev', 'next']]);
});

test('the reservation list can be filtered', function () {
    $paolo = apiStay($this->room201, 'Paolo Reyes', ['check_in' => '2026-11-28', 'check_out' => '2026-11-30']);
    $andrea = apiStay($this->room202, 'Andrea Lim', ['check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'status' => ReservationStatus::CheckedOut]);
    $cancelled = apiStay($this->room202, 'Juan Cruz', ['check_in' => '2026-12-05', 'check_out' => '2026-12-07', 'status' => ReservationStatus::Cancelled]);

    $ids = fn (string $query) => collect($this->getJson("/api/v1/reservations?{$query}")->assertOk()->json('data'))->pluck('id')->all();

    expect($ids('status=checked_out'))->toBe([$andrea->id])
        ->and($ids('from=2026-11-29&to=2026-12-06'))->toBe([$paolo->id, $cancelled->id])
        ->and($ids('search=andr'))->toBe([$andrea->id])
        ->and($ids('status=bogus&from=garbage&search[]=x'))->toBe([$andrea->id, $paolo->id, $cancelled->id]);
});

test('the weekly room calendar is available', function () {
    apiStay($this->room201, 'Paolo Reyes');

    $this->getJson('/api/v1/reservations/calendar?start=2026-11-24')
        ->assertOk()
        ->assertJsonPath('data.days.0', '2026-11-24')
        ->assertJsonPath('data.today', '2026-11-26')
        ->assertJsonPath('data.rooms.0.number', '201')
        ->assertJsonPath('data.rooms.0.bars.0.label', 'Paolo Reyes');

    // An impossible start date falls back to the default week instead of rolling over.
    $this->getJson('/api/v1/reservations/calendar?start=2026-02-31')->assertOk()->assertJsonPath('data.days.0', '2026-11-24');
});

test('a reservation shows its detail, balance and allowed actions', function () {
    $stay = apiStay($this->room202, 'Juan Cruz', ['source' => BookingSource::Suitescape]);
    $stay->postRoomCharge();

    $this->getJson("/api/v1/reservations/{$stay->id}")
        ->assertOk()
        ->assertJsonPath('data', [
            'id' => $stay->id,
            'guest_id' => $stay->guest_id,
            'guest' => 'Juan Cruz',
            'room_id' => $this->room202->id,
            'room' => '202',
            'room_type' => 'Deluxe Queen',
            'check_in' => '2026-11-26',
            'check_out' => '2026-11-29',
            'nights' => 3,
            'source' => 'suitescape',
            'status' => 'confirmed',
            'balance' => ['amount' => 960000, 'formatted' => '₱9,600.00'],
            'actions' => ['check_in', 'edit', 'cancel'],
            'check_in_blocked' => null,
            'check_out_blocked' => null,
        ]);

    $this->getJson('/api/v1/reservations/999999')->assertNotFound()->assertJsonStructure(['message']);
});

test('creating a reservation through the api has the same effects as the web', function () {
    Queue::fake();
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'k', 'enabled' => true]);
    $this->queen->updateQuietly(['listing_id' => 'SSP-DQ']);
    $existing = Guest::create(['name' => 'Juan Cruz']);

    $this->postJson('/api/v1/reservations', apiBooking($this->room201))
        ->assertCreated()
        ->assertJsonPath('data.guest_id', $existing->id)
        ->assertJsonPath('data.room', '201')
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.balance.amount', 640000);

    $reservation = Reservation::sole();
    expect(Guest::count())->toBe(1)
        ->and((int) FolioEntry::where('reservation_id', $reservation->id)->sum('amount'))->toBe(640000)
        ->and(ActivityLog::pluck('description')->all())->toBe(['Mika Flores created a reservation for Juan Cruz in room 201 (Nov 27 – Nov 29).'])
        ->and(SyncEvent::where('room_type_id', $this->queen->id)->count())->toBe(1);
});

test('invalid or conflicting bookings are rejected with the web messages', function (Closure $payload, string $field) {
    apiStay($this->room201, 'Paolo Reyes', ['check_in' => '2026-11-28', 'check_out' => '2026-11-30']);

    $this->postJson('/api/v1/reservations', $payload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Reservation::count())->toBe(1);
})->with([
    'checkout before check-in' => [fn () => apiBooking(test()->room202, ['check_out' => '2026-11-26']), 'check_out'],
    'overlapping stay' => [fn () => apiBooking(test()->room201), 'room_id'],
    'out of service' => [function () {
        WorkOrder::factory()->for(test()->room202)->create(['out_of_service_from' => '2026-11-27', 'out_of_service_through' => '2026-11-27']);

        return apiBooking(test()->room202);
    }, 'room_id'],
    'unknown source' => [fn () => apiBooking(test()->room202, ['source' => 'fax']), 'source'],
]);

test('editing a reservation through the api moves it and re-posts the charge', function () {
    $stay = apiStay($this->room201, 'Juan Cruz');
    $stay->postRoomCharge();

    $this->putJson("/api/v1/reservations/{$stay->id}", ['room_id' => $this->room202->id, 'check_in' => '2026-11-26', 'check_out' => '2026-11-30'])
        ->assertOk()
        ->assertJsonPath('data.room', '202')
        ->assertJsonPath('data.nights', 4)
        ->assertJsonPath('data.balance.amount', 1280000);

    expect(ActivityLog::pluck('description')->all())->toBe(['Mika Flores changed the reservation for Juan Cruz to room 202 (Nov 26 – Nov 30).']);
});

test('edits keep the availability and lifecycle rules', function () {
    $stay = apiStay($this->room201, 'Juan Cruz');
    apiStay($this->room202, 'Paolo Reyes', ['check_in' => '2026-11-28', 'check_out' => '2026-11-30']);

    $this->putJson("/api/v1/reservations/{$stay->id}", ['room_id' => $this->room202->id, 'check_in' => '2026-11-26', 'check_out' => '2026-11-29'])
        ->assertUnprocessable()->assertJsonValidationErrors('room_id');

    $stay->update(['status' => ReservationStatus::CheckedIn]);
    $this->putJson("/api/v1/reservations/{$stay->id}", ['room_id' => $this->room201->id, 'check_in' => '2026-11-26', 'check_out' => '2026-12-01'])
        ->assertUnprocessable()->assertJsonValidationErrors('reservation');

    expect($stay->fresh()->check_out->toDateString())->toBe('2026-11-29');
});

test('managers can use the reservations api', function () {
    Sanctum::actingAs(User::factory()->create(['role' => Role::Manager]));

    $this->getJson('/api/v1/reservations')->assertOk();
    $this->postJson('/api/v1/reservations', apiBooking($this->room201))->assertCreated();
});

test('housekeepers cannot use the reservations api', function (string $method, Closure $path) {
    Sanctum::actingAs(User::factory()->create(['role' => Role::Housekeeper]));
    $stay = apiStay($this->room201, 'Juan Cruz');

    $this->json($method, $path($stay), apiBooking($this->room202))->assertForbidden()->assertJsonStructure(['message']);

    expect(Reservation::count())->toBe(1);
})->with([
    'list' => ['GET', fn () => '/api/v1/reservations'],
    'calendar' => ['GET', fn () => '/api/v1/reservations/calendar'],
    'show' => ['GET', fn (Reservation $r) => "/api/v1/reservations/{$r->id}"],
    'create' => ['POST', fn () => '/api/v1/reservations'],
    'edit' => ['PUT', fn (Reservation $r) => "/api/v1/reservations/{$r->id}"],
]);
