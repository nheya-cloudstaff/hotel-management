<?php

use App\Enums\FolioEntryType;
use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\FolioEntry;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->clerk = User::factory()->create(['role' => Role::Receptionist, 'name' => 'Mika Flores']);
    $this->actingAs($this->clerk);
    $this->room = Room::factory()->for(RoomType::factory()->create(['base_rate' => 320000]))->create(['number' => '202']);
});

/**
 * A reservation in room 202 with its room charge posted (3 nights × ₱3,200 = ₱9,600).
 */
function folioStay(array $attributes = []): Reservation
{
    $reservation = Reservation::factory()->for(test()->room)->for(Guest::factory()->create(['name' => 'Juan Cruz']))->create([
        'check_in' => '2026-11-26', 'check_out' => '2026-11-29', ...$attributes,
    ]);
    $reservation->postRoomCharge();

    return $reservation;
}

function pay(Reservation $reservation, int $centavos, PaymentMethod $method = PaymentMethod::Cash): FolioEntry
{
    return $reservation->folioEntries()->create([
        'type' => FolioEntryType::Payment, 'description' => 'Payment', 'amount' => $centavos, 'method' => $method,
    ]);
}

test('booking a reservation posts its room charge', function () {
    $this->post('/reservations', [
        'guest_name' => 'Juan Cruz', 'room_id' => $this->room->id,
        'check_in' => '2026-11-26', 'check_out' => '2026-11-29', 'source' => 'direct',
    ])->assertSessionHasNoErrors();

    $entry = Reservation::sole()->folioEntries()->sole();
    expect($entry->type)->toBe(FolioEntryType::RoomCharge)
        ->and($entry->amount)->toBe(960000)
        ->and($entry->description)->toBe('Room 202 · 3 nights × ₱3,200.00');
});

test('editing the stay recalculates the room charge', function () {
    $reservation = folioStay();
    $suite = Room::factory()->for(RoomType::factory()->create(['base_rate' => 560000]))->create(['number' => '301']);

    $this->put("/reservations/{$reservation->id}", [
        'room_id' => $suite->id, 'check_in' => '2026-11-26', 'check_out' => '2026-11-28',
    ])->assertSessionHasNoErrors();

    $entry = $reservation->folioEntries()->sole();
    expect($entry->amount)->toBe(1120000)
        ->and($entry->description)->toBe('Room 301 · 2 nights × ₱5,600.00');
});

test('cancelling removes the room charge but keeps payments', function () {
    $reservation = folioStay();
    pay($reservation, 100000);

    $this->post("/reservations/{$reservation->id}/cancel")->assertSessionHasNoErrors();

    expect($reservation->folioEntries()->pluck('type')->all())->toBe([FolioEntryType::Payment]);
});

test('recording a payment adds a folio line and an activity entry', function () {
    $reservation = folioStay();
    Carbon::setTestNow('2026-11-26 15:30');

    $this->from("/cashiering/{$reservation->id}")
        ->post("/cashiering/{$reservation->id}/payments", ['amount' => '1500.50', 'method' => 'gcash', 'reference' => 'GC-8812'])
        ->assertRedirect("/cashiering/{$reservation->id}")
        ->assertSessionHasNoErrors();

    $payment = $reservation->folioEntries()->where('type', FolioEntryType::Payment)->sole();
    expect($payment->amount)->toBe(150050)
        ->and($payment->method)->toBe(PaymentMethod::GCash)
        ->and($payment->reference)->toBe('GC-8812')
        ->and($payment->user_id)->toBe($this->clerk->id)
        ->and($reservation->balance())->toBe(809950)
        ->and(ActivityLog::where('user_id', $this->clerk->id)->pluck('description')->all())
        ->toBe(['Mika Flores recorded a ₱1,500.50 GCash payment for Juan Cruz (room 202).']);
});

test('the full balance can be paid', function () {
    $reservation = folioStay();

    $this->post("/cashiering/{$reservation->id}/payments", ['amount' => '9600', 'method' => 'cash'])->assertSessionHasNoErrors();

    expect($reservation->balance())->toBe(0);
});

test('invalid payments are rejected', function (array $payload, string $field) {
    $reservation = folioStay();
    pay($reservation, 900000);

    $this->post("/cashiering/{$reservation->id}/payments", [...['amount' => '100', 'method' => 'card'], ...$payload])
        ->assertSessionHasErrors($field);

    expect($reservation->folioEntries()->count())->toBe(2)
        ->and(ActivityLog::count())->toBe(0);
})->with([
    'zero' => [['amount' => '0'], 'amount'],
    'negative' => [['amount' => '-5'], 'amount'],
    'not a number' => [['amount' => 'abc'], 'amount'],
    'more than the balance' => [['amount' => '600.01'], 'amount'],
    'too many decimals' => [['amount' => '10.001'], 'amount'],
    'unknown method' => [['method' => 'cheque'], 'method'],
    'missing method' => [['method' => ''], 'method'],
    'reference too long' => [['reference' => str_repeat('x', 101)], 'reference'],
]);

test('the cashiering page lists active folios with their totals', function () {
    $reservation = folioStay();
    pay($reservation, 200000);
    folioStay(['check_in' => '2026-12-01', 'check_out' => '2026-12-03', 'status' => ReservationStatus::Cancelled]);
    folioStay(['check_in' => '2026-12-05', 'check_out' => '2026-12-06', 'status' => ReservationStatus::NoShow]);

    $this->get('/cashiering')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('cashiering')
            ->where('folios', [
                ['id' => $reservation->id, 'guest' => 'Juan Cruz', 'room' => '202', 'status' => 'confirmed', 'charges' => 960000, 'payments' => 200000, 'balance' => 760000],
            ]));
});

test('the folio view lists each line item', function () {
    Carbon::setTestNow('2026-11-26 09:00');
    $reservation = folioStay();
    $payment = pay($reservation, 200000, PaymentMethod::BankTransfer);
    $payment->update(['reference' => 'BDO-1234']);
    $charge = $reservation->folioEntries()->where('type', FolioEntryType::RoomCharge)->sole();

    $this->get("/cashiering/{$reservation->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('folio')
            ->where('folio.id', $reservation->id)
            ->where('folio.guest', 'Juan Cruz')
            ->where('folio.room', '202')
            ->where('folio.check_in', '2026-11-26')
            ->where('folio.check_out', '2026-11-29')
            ->where('folio.charges', 960000)
            ->where('folio.payments', 200000)
            ->where('folio.balance', 760000)
            ->where('folio.entries', [
                ['id' => $charge->id, 'type' => 'room_charge', 'description' => 'Room 202 · 3 nights × ₱3,200.00', 'method' => null, 'reference' => null, 'amount' => 960000, 'posted_on' => '2026-11-26'],
                ['id' => $payment->id, 'type' => 'payment', 'description' => 'Payment', 'method' => 'bank_transfer', 'reference' => 'BDO-1234', 'amount' => 200000, 'posted_on' => '2026-11-26'],
            ]));
});

test('the reservation detail shows the folio balance', function () {
    $reservation = folioStay();
    pay($reservation, 300000);

    $this->get("/reservations/{$reservation->id}")
        ->assertInertia(fn (Assert $page) => $page->where('selected.balance', 660000));
});

test('checkout is blocked while a balance is due', function () {
    $reservation = folioStay(['status' => ReservationStatus::CheckedIn]);
    pay($reservation, 900000);

    $this->get("/reservations/{$reservation->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('selected.actions', [])
            ->where('selected.check_out_blocked', 'A balance of ₱600.00 is still due.'));

    $this->post("/reservations/{$reservation->id}/check-out")->assertSessionHasErrors(['reservation' => 'A balance of ₱600.00 is still due.']);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::CheckedIn);
});

test('checkout is allowed once the folio is settled', function () {
    $reservation = folioStay(['status' => ReservationStatus::CheckedIn]);
    pay($reservation, 960000);

    $this->get("/reservations/{$reservation->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('selected.actions', ['check_out'])
            ->where('selected.check_out_blocked', null));

    $this->post("/reservations/{$reservation->id}/check-out")->assertSessionHasNoErrors();

    expect($reservation->fresh()->status)->toBe(ReservationStatus::CheckedOut);
});

test('housekeepers cannot open cashiering', function (string $method, string $path) {
    $reservation = folioStay();

    $this->actingAs(User::factory()->create(['role' => Role::Housekeeper]))
        ->{$method}(str_replace('{id}', (string) $reservation->id, $path), ['amount' => '100', 'method' => 'cash'])
        ->assertForbidden();

    expect($reservation->folioEntries()->count())->toBe(1);
})->with([
    'list' => ['get', '/cashiering'],
    'folio' => ['get', '/cashiering/{id}'],
    'payment' => ['post', '/cashiering/{id}/payments'],
]);

test('the seeder posts room charges and settles Andrea Lim', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-26 10:00', 'Asia/Manila'));
    $this->room->delete();

    $this->seed();

    $balances = Reservation::with('guest')->orderBy('id')->get()
        ->mapWithKeys(fn (Reservation $r) => [$r->guest->name => $r->balance()])->all();

    expect($balances)->toBe([
        'Maria Santos' => 960000,
        'Paolo Reyes' => 960000,
        'Andrea Lim' => 0,
        'Daniel Cruz' => 1230000,
        'Camille Tan' => 2240000,
    ]);
});
