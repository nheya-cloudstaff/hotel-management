<?php

use App\Enums\FolioEntryType;
use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores']);
    $this->rate = RoomType::factory()->create(['base_rate' => 320000]);
    $this->room = Room::factory()->for($this->rate)->create(['number' => '202']);
    Sanctum::actingAs($this->clerk);
});

/**
 * A stay with its room charge posted (3 nights × ₱3,200 = ₱9,600 unless the dates say otherwise).
 */
function apiFolio(string $guest = 'Juan Cruz', array $attributes = [], ?Room $room = null): Reservation
{
    $stay = Reservation::factory()->for($room ?? test()->room)->for(Guest::firstOrCreate(['name' => $guest]))
        ->create(['check_in' => '2026-11-26', 'check_out' => '2026-11-29', ...$attributes]);
    $stay->postRoomCharge();

    return $stay;
}

function apiPayment(Reservation $stay, int $centavos): void
{
    $stay->folioEntries()->create(['type' => FolioEntryType::Payment, 'description' => 'Payment', 'amount' => $centavos, 'method' => PaymentMethod::Cash]);
}

test('open folios are listed with their totals', function () {
    $later = apiFolio('Paolo Reyes', ['check_in' => '2026-11-27', 'check_out' => '2026-11-28'], Room::factory()->for($this->rate)->create(['number' => '203']));
    $juan = apiFolio();
    apiPayment($juan, 100000);
    apiFolio('Ana Cruz', ['status' => ReservationStatus::Cancelled], Room::factory()->for($this->rate)->create(['number' => '204']));

    $this->getJson('/api/v1/folios')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0', [
            'id' => $juan->id,
            'guest' => 'Juan Cruz',
            'room' => '202',
            'status' => 'confirmed',
            'charges' => ['amount' => 960000, 'formatted' => '₱9,600.00'],
            'payments' => ['amount' => 100000, 'formatted' => '₱1,000.00'],
            'balance' => ['amount' => 860000, 'formatted' => '₱8,600.00'],
        ])
        ->assertJsonPath('data.1.id', $later->id)
        ->assertJsonPath('meta.total', 2);
});

test('a folio shows its line items and totals', function () {
    Carbon::setTestNow('2026-11-26 10:00');
    $stay = apiFolio();
    apiPayment($stay, 160000);

    $this->getJson("/api/v1/folios/{$stay->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $stay->id)
        ->assertJsonPath('data.guest', 'Juan Cruz')
        ->assertJsonPath('data.check_in', '2026-11-26')
        ->assertJsonPath('data.check_out', '2026-11-29')
        ->assertJsonPath('data.balance', ['amount' => 800000, 'formatted' => '₱8,000.00'])
        ->assertJsonPath('data.entries.0.type', 'room_charge')
        ->assertJsonPath('data.entries.0.amount', ['amount' => 960000, 'formatted' => '₱9,600.00'])
        ->assertJsonPath('data.entries.1', [
            'id' => $stay->folioEntries()->where('type', FolioEntryType::Payment)->value('id'),
            'type' => 'payment',
            'description' => 'Payment',
            'method' => 'cash',
            'reference' => null,
            'amount' => ['amount' => 160000, 'formatted' => '₱1,600.00'],
            'posted_on' => '2026-11-26',
        ]);

    $this->getJson('/api/v1/folios/999999')->assertNotFound()->assertJsonStructure(['message']);
});

test('a payment in centavos is posted and logged like the web', function () {
    $stay = apiFolio();

    $this->postJson("/api/v1/folios/{$stay->id}/payments", ['amount' => 150050, 'method' => 'gcash', 'reference' => 'GC-8812'])
        ->assertCreated()
        ->assertJsonPath('data.id', $stay->id)
        ->assertJsonPath('data.balance.amount', 809950)
        ->assertJsonPath('data.entries.1.reference', 'GC-8812');

    $payment = $stay->folioEntries()->where('type', FolioEntryType::Payment)->sole();
    expect($payment->amount)->toBe(150050)
        ->and($payment->method)->toBe(PaymentMethod::GCash)
        ->and($payment->user_id)->toBe($this->clerk->id)
        ->and(ActivityLog::pluck('description')->all())->toBe(['Mika Flores recorded a ₱1,500.50 GCash payment for Juan Cruz (room 202).']);
});

test('invalid api payments are rejected and nothing is posted', function (array $payload, string $field, ?string $message = null) {
    $stay = apiFolio();
    apiPayment($stay, 900000);

    $response = $this->postJson("/api/v1/folios/{$stay->id}/payments", [...['amount' => 10000, 'method' => 'card'], ...$payload])
        ->assertUnprocessable();
    $message ? $response->assertJsonValidationErrors([$field => $message]) : $response->assertJsonValidationErrors($field);

    expect($stay->folioEntries()->count())->toBe(2)
        ->and(ActivityLog::count())->toBe(0);
})->with([
    'more than the balance' => [['amount' => 60001], 'amount', 'The amount cannot be more than the balance of ₱600.00.'],
    'zero' => [['amount' => 0], 'amount'],
    'pesos with decimals' => [['amount' => 100.5], 'amount'],
    'not a number' => [['amount' => 'abc'], 'amount'],
    'unknown method' => [['method' => 'cheque'], 'method'],
]);

test('a settled folio takes no more payments', function () {
    $stay = apiFolio();
    apiPayment($stay, 960000);

    $this->postJson("/api/v1/folios/{$stay->id}/payments", ['amount' => 100, 'method' => 'cash'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount' => 'This folio has no balance due.']);
});

test('managers can use cashiering through the api', function () {
    Sanctum::actingAs(User::factory()->create(['role' => Role::Manager]));
    $stay = apiFolio();

    $this->getJson('/api/v1/folios')->assertOk();
    $this->postJson("/api/v1/folios/{$stay->id}/payments", ['amount' => 100, 'method' => 'cash'])->assertCreated();
});

test('housekeepers cannot use cashiering through the api', function (string $method, string $suffix) {
    Sanctum::actingAs(User::factory()->create(['role' => Role::Housekeeper]));
    $stay = apiFolio();

    $this->json($method, '/api/v1/folios'.($suffix === '' ? '' : str_replace('{id}', (string) $stay->id, $suffix)), ['amount' => 100, 'method' => 'cash'])
        ->assertForbidden()
        ->assertJsonStructure(['message']);

    expect($stay->folioEntries()->count())->toBe(1);
})->with([
    'list' => ['GET', ''],
    'show' => ['GET', '/{id}'],
    'pay' => ['POST', '/{id}/payments'],
]);
