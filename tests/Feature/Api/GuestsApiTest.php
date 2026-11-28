<?php

use App\Enums\BookingSource;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores']);
    $this->room = Room::factory()->create(['number' => '202']);
    Sanctum::actingAs($this->clerk);
});

function apiGuestStay(Guest $guest, string $in, string $out, BookingSource $source = BookingSource::Direct, ReservationStatus $status = ReservationStatus::Confirmed): Reservation
{
    return Reservation::factory()->for($guest)->for(test()->room)->create(['check_in' => $in, 'check_out' => $out, 'source' => $source, 'status' => $status]);
}

test('guests are listed by name with their last stay', function () {
    $juan = Guest::factory()->create(['name' => 'Juan Cruz']);
    $ana = Guest::factory()->create(['name' => 'Ana Lopez']);
    apiGuestStay($juan, '2026-10-01', '2026-10-03', BookingSource::WalkIn, ReservationStatus::CheckedOut);
    $latest = apiGuestStay($juan, '2026-11-27', '2026-11-29', BookingSource::Suitescape);

    $this->getJson('/api/v1/guests')
        ->assertOk()
        ->assertJsonPath('data', [
            ['id' => $ana->id, 'name' => 'Ana Lopez', 'last_stay' => null],
            ['id' => $juan->id, 'name' => 'Juan Cruz', 'last_stay' => [
                'id' => $latest->id, 'room' => '202', 'check_in' => '2026-11-27', 'check_out' => '2026-11-29', 'source' => 'suitescape',
            ]],
        ])
        ->assertJsonPath('meta.total', 2);
});

test('guests can be searched by name', function (string $query, array $expected) {
    foreach (['Juan Cruz', 'Ana Lopez', '100% Travel Co', 'Cruz_Family'] as $name) {
        Guest::factory()->create(['name' => $name]);
    }

    $names = collect($this->getJson('/api/v1/guests?'.$query)->assertOk()->json('data'))->pluck('name')->all();

    expect($names)->toBe($expected);
})->with([
    'partial, any case' => ['search=CRUZ', ['Cruz_Family', 'Juan Cruz']],
    'percent is literal' => ['search=%25', ['100% Travel Co']],
    'underscore is literal' => ['search=_', ['Cruz_Family']],
    'blank shows everyone' => ['search=', ['100% Travel Co', 'Ana Lopez', 'Cruz_Family', 'Juan Cruz']],
    'array is ignored' => ['search[]=Ana', ['100% Travel Co', 'Ana Lopez', 'Cruz_Family', 'Juan Cruz']],
]);

test('a guest shows contact details and every stay, newest first', function () {
    $juan = Guest::factory()->create(['name' => 'Juan Cruz', 'email' => 'juan@example.com', 'phone' => '+63 917 555 0101']);
    $old = apiGuestStay($juan, '2026-10-01', '2026-10-03', BookingSource::WalkIn, ReservationStatus::CheckedOut);
    $new = apiGuestStay($juan, '2026-11-27', '2026-11-29', BookingSource::Suitescape);

    $this->getJson("/api/v1/guests/{$juan->id}")
        ->assertOk()
        ->assertJsonPath('data', [
            'id' => $juan->id,
            'name' => 'Juan Cruz',
            'email' => 'juan@example.com',
            'phone' => '+63 917 555 0101',
            'reservations' => [
                ['id' => $new->id, 'room' => '202', 'check_in' => '2026-11-27', 'check_out' => '2026-11-29', 'source' => 'suitescape', 'status' => 'confirmed'],
                ['id' => $old->id, 'room' => '202', 'check_in' => '2026-10-01', 'check_out' => '2026-10-03', 'source' => 'walk_in', 'status' => 'checked_out'],
            ],
        ]);

    $this->getJson('/api/v1/guests/999999')->assertNotFound()->assertJsonStructure(['message']);
});

test('contact details are updated and logged like the web', function () {
    $juan = Guest::factory()->create(['name' => 'Juan Cruz', 'email' => null, 'phone' => null]);

    $this->putJson("/api/v1/guests/{$juan->id}", ['name' => 'Juan dela Cruz', 'email' => 'juan@example.com', 'phone' => '0917 555 0101'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Juan dela Cruz')
        ->assertJsonPath('data.email', 'juan@example.com')
        ->assertJsonPath('data.phone', '0917 555 0101');

    $this->putJson("/api/v1/guests/{$juan->id}", ['name' => 'Juan dela Cruz', 'email' => 'juan@example.com', 'phone' => '0917 555 0101'])->assertOk();

    expect(ActivityLog::pluck('description')->all())->toBe(['Mika Flores updated the contact details for Juan dela Cruz (formerly Juan Cruz).']);
});

test('invalid guest updates are rejected and change nothing', function (array $payload, string $field, ?string $message) {
    Guest::factory()->create(['name' => 'Ana Lopez']);
    $juan = Guest::factory()->create(['name' => 'Juan Cruz', 'email' => 'juan@example.com']);

    $response = $this->putJson("/api/v1/guests/{$juan->id}", [...['name' => 'Juan Cruz', 'email' => 'juan@example.com', 'phone' => null], ...$payload])
        ->assertUnprocessable();
    $message ? $response->assertJsonValidationErrors([$field => $message]) : $response->assertJsonValidationErrors($field);

    expect($juan->fresh()->only(['name', 'email']))->toBe(['name' => 'Juan Cruz', 'email' => 'juan@example.com'])
        ->and(ActivityLog::count())->toBe(0);
})->with([
    'taken name' => [['name' => 'Ana Lopez'], 'name', 'Another guest already has this name.'],
    'missing name' => [['name' => ''], 'name', null],
    'bad email' => [['email' => 'not-an-email'], 'email', null],
]);

test('managers can use the guest directory api', function () {
    Sanctum::actingAs(User::factory()->create(['role' => Role::Manager]));
    $juan = Guest::factory()->create(['name' => 'Juan Cruz']);

    $this->getJson('/api/v1/guests')->assertOk();
    $this->putJson("/api/v1/guests/{$juan->id}", ['name' => 'Juan Cruz', 'email' => 'juan@example.com'])->assertOk();
});

test('housekeepers cannot use the guest directory api', function (string $method, string $suffix) {
    Sanctum::actingAs(User::factory()->create(['role' => Role::Housekeeper]));
    $juan = Guest::factory()->create(['name' => 'Juan Cruz']);

    $this->json($method, "/api/v1/guests{$suffix}" === '/api/v1/guests' ? '/api/v1/guests' : str_replace('{id}', (string) $juan->id, "/api/v1/guests{$suffix}"), ['name' => 'Changed'])
        ->assertForbidden()
        ->assertJsonStructure(['message']);

    expect($juan->fresh()->name)->toBe('Juan Cruz');
})->with([
    'list' => ['GET', ''],
    'show' => ['GET', '/{id}'],
    'update' => ['PUT', '/{id}'],
]);
