<?php

use App\Enums\BookingSource;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores']);
    $this->actingAs($this->clerk);
    $this->room = Room::factory()->create(['number' => '202']);
});

function stayFor(Guest $guest, Room $room, string $in, string $out, BookingSource $source = BookingSource::Direct, ReservationStatus $status = ReservationStatus::Confirmed): Reservation
{
    return Reservation::factory()->for($guest)->for($room)->create(['check_in' => $in, 'check_out' => $out, 'source' => $source, 'status' => $status]);
}

test('the directory lists guests by name with their last listed stay', function () {
    $juan = Guest::factory()->create(['name' => 'Juan Cruz']);
    $ana = Guest::factory()->create(['name' => 'Ana Lopez']);
    stayFor($juan, $this->room, '2026-10-01', '2026-10-03', BookingSource::WalkIn, ReservationStatus::CheckedOut);
    $latest = stayFor($juan, $this->room, '2026-11-27', '2026-11-29', BookingSource::Suitescape);

    $this->get('/guests')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guests')
            ->where('search', '')
            ->where('guests', [
                ['id' => $ana->id, 'name' => 'Ana Lopez', 'last_stay' => null],
                ['id' => $juan->id, 'name' => 'Juan Cruz', 'last_stay' => [
                    'id' => $latest->id, 'room' => '202', 'check_in' => '2026-11-27', 'check_out' => '2026-11-29', 'source' => 'suitescape',
                ]],
            ]));
});

test('the directory can be searched by name', function (string $query, array $expected) {
    Guest::factory()->create(['name' => 'Juan Cruz']);
    Guest::factory()->create(['name' => 'Daniel Cruz']);
    Guest::factory()->create(['name' => 'Ana Lopez']);

    $this->get("/guests?{$query}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('guests', fn ($guests) => collect($guests)->pluck('name')->all() === $expected));
})->with([
    'partial, case-insensitive' => ['search=cRuZ', ['Daniel Cruz', 'Juan Cruz']],
    'first name' => ['search=ana', ['Ana Lopez']],
    'no match' => ['search=zzz', []],
    'wildcards are literal' => ['search=%25', []],
    'blank' => ['search=++', ['Ana Lopez', 'Daniel Cruz', 'Juan Cruz']],
    'array is ignored' => ['search[]=cruz', ['Ana Lopez', 'Daniel Cruz', 'Juan Cruz']],
]);

test('the search term is echoed back trimmed', function () {
    $this->get('/guests?search=+cruz+')->assertInertia(fn (Assert $page) => $page->where('search', 'cruz'));
});

test('the guest detail shows contact fields and every reservation, newest first', function () {
    $guest = Guest::factory()->create(['name' => 'Juan Cruz', 'email' => 'juan@example.test', 'phone' => '+63 917 555 0101']);
    $old = stayFor($guest, $this->room, '2026-10-01', '2026-10-03', BookingSource::WalkIn, ReservationStatus::CheckedOut);
    $new = stayFor($guest, $this->room, '2026-11-27', '2026-11-29', BookingSource::Suitescape);
    stayFor(Guest::factory()->create(), $this->room, '2026-12-05', '2026-12-06');

    $this->get("/guests/{$guest->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guest')
            ->where('guest', [
                'id' => $guest->id,
                'name' => 'Juan Cruz',
                'email' => 'juan@example.test',
                'phone' => '+63 917 555 0101',
                'reservations' => [
                    ['id' => $new->id, 'room' => '202', 'check_in' => '2026-11-27', 'check_out' => '2026-11-29', 'source' => 'suitescape', 'status' => 'confirmed'],
                    ['id' => $old->id, 'room' => '202', 'check_in' => '2026-10-01', 'check_out' => '2026-10-03', 'source' => 'walk_in', 'status' => 'checked_out'],
                ],
            ]));
});

test('contact fields can be edited and the change is logged', function () {
    $guest = Guest::factory()->create(['name' => 'Juan Cruz']);

    $this->from("/guests/{$guest->id}")
        ->put("/guests/{$guest->id}", ['name' => 'Juan dela Cruz', 'email' => 'juan@example.test', 'phone' => '+63 917 555 0101'])
        ->assertRedirect("/guests/{$guest->id}")
        ->assertSessionHasNoErrors();

    $guest->refresh();
    expect($guest->name)->toBe('Juan dela Cruz')
        ->and($guest->email)->toBe('juan@example.test')
        ->and($guest->phone)->toBe('+63 917 555 0101')
        ->and(ActivityLog::pluck('description')->all())->toBe(['Mika Flores updated the contact details for Juan dela Cruz (formerly Juan Cruz).']);
});

test('saving without changes is not logged', function () {
    $guest = Guest::factory()->create(['name' => 'Juan Cruz', 'email' => null, 'phone' => null]);

    $this->put("/guests/{$guest->id}", ['name' => 'Juan Cruz', 'email' => '', 'phone' => ''])->assertSessionHasNoErrors();

    expect(ActivityLog::count())->toBe(0);
});

test('email and phone can be cleared', function () {
    $guest = Guest::factory()->create(['name' => 'Juan Cruz', 'email' => 'juan@example.test', 'phone' => '0917']);

    $this->put("/guests/{$guest->id}", ['name' => 'Juan Cruz', 'email' => '', 'phone' => ''])->assertSessionHasNoErrors();

    expect($guest->fresh()->email)->toBeNull()->and($guest->fresh()->phone)->toBeNull();
});

test('invalid contact details are rejected', function (array $payload, string $field) {
    $guest = Guest::factory()->create(['name' => 'Juan Cruz']);
    Guest::factory()->create(['name' => 'Ana Lopez']);

    $this->put("/guests/{$guest->id}", [...['name' => 'Juan Cruz', 'email' => '', 'phone' => ''], ...$payload])
        ->assertSessionHasErrors($field);

    expect($guest->fresh()->name)->toBe('Juan Cruz')->and(ActivityLog::count())->toBe(0);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'name of another guest' => [['name' => 'ana lopez'], 'name'],
    'bad email' => [['email' => 'not-an-email'], 'email'],
    'phone too long' => [['phone' => str_repeat('1', 31)], 'phone'],
]);

test('keeping the same name is allowed', function () {
    $guest = Guest::factory()->create(['name' => 'Juan Cruz']);

    $this->put("/guests/{$guest->id}", ['name' => 'Juan Cruz', 'email' => 'juan@example.test', 'phone' => ''])->assertSessionHasNoErrors();

    expect(ActivityLog::pluck('description')->all())->toBe(['Mika Flores updated the contact details for Juan Cruz.']);
});

test('guest names are unique in the database', function () {
    Guest::factory()->create(['name' => 'Juan Cruz']);

    expect(fn () => Guest::factory()->create(['name' => 'juan cruz']))->toThrow(UniqueConstraintViolationException::class);
});

test('housekeepers cannot open the guest directory', function (string $method, string $suffix) {
    $guest = Guest::factory()->create(['name' => 'Juan Cruz']);

    $this->actingAs(User::factory()->create(['role' => Role::Housekeeper]))
        ->{$method}(str_replace('{id}', (string) $guest->id, "/guests{$suffix}"), ['name' => 'X'])
        ->assertForbidden();

    expect($guest->fresh()->name)->toBe('Juan Cruz');
})->with([
    'list' => ['get', ''],
    'detail' => ['get', '/{id}'],
    'edit' => ['put', '/{id}'],
]);

test('the seeder gives sample guests contact details', function () {
    Room::query()->delete();
    RoomType::query()->delete();
    User::query()->delete();
    Carbon::setTestNow(Carbon::parse('2026-11-26 10:00', 'Asia/Manila'));

    $this->seed();

    $maria = Guest::where('name', 'Maria Santos')->sole();
    expect($maria->email)->toBe('maria.santos@example.test')
        ->and($maria->phone)->toStartWith('+63')
        ->and(Guest::whereNull('email')->count())->toBe(0);
});
