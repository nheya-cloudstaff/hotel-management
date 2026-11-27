<?php

use App\Enums\FolioEntryType;
use App\Enums\InventoryStatus;
use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\DailyReport;
use App\Models\FolioEntry;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Property::factory()->create(['business_date' => '2026-11-26']);
    $this->manager = User::factory()->create(['role' => Role::Manager, 'name' => 'Hotel Manager']);
    $this->actingAs($this->manager);
    $this->rooms = collect(['101', '102', '103', '201'])->mapWithKeys(fn ($n) => [$n => Room::factory()->create(['number' => $n])]);
});

function auditStay(Room $room, string $guest, string $in, string $out, ReservationStatus $status): Reservation
{
    $reservation = Reservation::factory()->for($room)->for(Guest::factory()->create(['name' => $guest]))->create([
        'check_in' => $in, 'check_out' => $out, 'status' => $status,
    ]);
    $reservation->postRoomCharge();

    return $reservation;
}

function payment(Reservation $reservation, int $amount, string $at): void
{
    Carbon::setTestNow($at);
    $reservation->folioEntries()->create(['type' => FolioEntryType::Payment, 'description' => 'Cash payment', 'amount' => $amount, 'method' => PaymentMethod::Cash]);
    Carbon::setTestNow();
}

test('the night audit page shows pending arrivals, departures and blockers', function () {
    $departure = auditStay($this->rooms['201'], 'Andrea Lim', '2026-11-24', '2026-11-26', ReservationStatus::CheckedIn);
    $arrival = auditStay($this->rooms['102'], 'Paolo Reyes', '2026-11-26', '2026-11-28', ReservationStatus::Confirmed);
    auditStay($this->rooms['101'], 'In House', '2026-11-25', '2026-11-28', ReservationStatus::CheckedIn);

    $this->get('/night-audit')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('night-audit')
            ->where('business_date', '2026-11-26')
            ->where('departures', [['id' => $departure->id, 'guest' => 'Andrea Lim', 'room' => '201']])
            ->where('arrivals', [['id' => $arrival->id, 'guest' => 'Paolo Reyes', 'room' => '102']])
            ->where('blockers', ['Andrea Lim (room 201) has not checked out.', 'Paolo Reyes (room 102) has not checked in.']));
});

test('closing is rejected while arrivals or departures are unresolved', function () {
    auditStay($this->rooms['102'], 'Paolo Reyes', '2026-11-26', '2026-11-28', ReservationStatus::Confirmed);

    $this->post('/night-audit/close', ['business_date' => '2026-11-26'])->assertSessionHasErrors(['close' => 'Paolo Reyes (room 102) has not checked in.']);

    expect(Property::current()->business_date->toDateString())->toBe('2026-11-26')
        ->and(DailyReport::count())->toBe(0);
});

test('closing saves a snapshot, advances the business date and logs it', function () {
    payment(auditStay(Room::factory()->create(['number' => '301']), 'Earlier Guest', '2026-11-20', '2026-11-22', ReservationStatus::CheckedOut), 50000, '2026-11-25 09:00');
    DailyReport::factory()->create(['business_date' => '2026-11-25', 'last_folio_entry_id' => FolioEntry::max('id')]);

    $maria = auditStay($this->rooms['101'], 'Maria Santos', '2026-11-25', '2026-11-28', ReservationStatus::CheckedIn);
    $paolo = auditStay($this->rooms['102'], 'Paolo Reyes', '2026-11-26', '2026-11-28', ReservationStatus::CheckedIn);
    $andrea = auditStay($this->rooms['201'], 'Andrea Lim', '2026-11-24', '2026-11-26', ReservationStatus::CheckedOut);
    auditStay($this->rooms['102'], 'Cancelled', '2026-11-26', '2026-11-27', ReservationStatus::Cancelled);
    WorkOrder::factory()->for($this->rooms['103'])->create(['out_of_service_from' => '2026-11-25', 'out_of_service_through' => '2026-11-26']);
    $this->rooms['103']->update(['inventory_status' => InventoryStatus::OutOfService]);
    payment($maria, 100000, '2026-11-26 10:00');
    payment($andrea, 250050, '2026-11-27 00:30');

    Carbon::setTestNow('2026-11-27 01:00');
    $this->post('/night-audit/close', ['business_date' => '2026-11-26'])->assertSessionHasNoErrors();

    $report = DailyReport::where('business_date', '2026-11-26')->sole();
    expect($report->only(['physical_rooms', 'sellable_rooms', 'rooms_occupied', 'arrivals', 'departures', 'payments_taken']))->toBe([
        'physical_rooms' => 5,
        'sellable_rooms' => 4,
        'rooms_occupied' => 2,
        'arrivals' => 1,
        'departures' => 1,
        'payments_taken' => 350050,
    ])
        ->and($report->closed_by)->toBe($this->manager->id)
        ->and($report->last_folio_entry_id)->toBe(FolioEntry::max('id'))
        ->and(Property::current()->business_date->toDateString())->toBe('2026-11-27')
        ->and($this->rooms['103']->fresh()->inventory_status)->toBe(InventoryStatus::Sellable)
        ->and(ActivityLog::pluck('description')->last())->toBe('Hotel Manager closed business date Nov 26, 2026.');
});

test('a repeated close of an already closed date is rejected', function () {
    $this->post('/night-audit/close', ['business_date' => '2026-11-26'])->assertSessionHasNoErrors();

    $this->post('/night-audit/close', ['business_date' => '2026-11-26'])
        ->assertSessionHasErrors(['close' => 'This business date has already been closed.']);

    expect(Property::current()->business_date->toDateString())->toBe('2026-11-27')
        ->and(DailyReport::count())->toBe(1);
});

test('marking an arrival no-show frees its nights and removes the room charge', function () {
    $arrival = auditStay($this->rooms['102'], 'Paolo Reyes', '2026-11-26', '2026-11-28', ReservationStatus::Confirmed);

    $this->post("/night-audit/arrivals/{$arrival->id}/no-show")->assertSessionHasNoErrors();

    expect($arrival->fresh()->status)->toBe(ReservationStatus::NoShow)
        ->and($arrival->folioEntries()->count())->toBe(0)
        ->and(ActivityLog::pluck('description')->last())->toBe('Hotel Manager marked Paolo Reyes (room 102) as a no-show.');

    $this->post('/reservations', ['guest_name' => 'Walk In', 'room_id' => $this->rooms['102']->id, 'check_in' => '2026-11-26', 'check_out' => '2026-11-28', 'source' => 'walk_in'])
        ->assertSessionHasNoErrors();
});

test('only confirmed arrivals due today can be marked no-show', function (string $in, ReservationStatus $status) {
    $stay = auditStay($this->rooms['102'], 'Paolo Reyes', $in, '2026-11-29', $status);

    $this->post("/night-audit/arrivals/{$stay->id}/no-show")->assertSessionHasErrors('reservation');

    expect($stay->fresh()->status)->toBe($status);
})->with([
    'checked out' => ['2026-11-26', ReservationStatus::CheckedOut],
    'arrives tomorrow' => ['2026-11-27', ReservationStatus::Confirmed],
    'already checked in' => ['2026-11-26', ReservationStatus::CheckedIn],
    'cancelled' => ['2026-11-26', ReservationStatus::Cancelled],
]);

test('reports show a closed date snapshot, a live current date, or nothing', function () {
    DailyReport::factory()->create([
        'business_date' => '2026-11-25', 'physical_rooms' => 6, 'sellable_rooms' => 5, 'rooms_occupied' => 3,
        'arrivals' => 2, 'departures' => 1, 'payments_taken' => 820000, 'closed_at' => '2026-11-25 23:30',
    ]);
    auditStay($this->rooms['101'], 'Maria Santos', '2026-11-25', '2026-11-28', ReservationStatus::CheckedIn);

    $this->get('/reports?date=2026-11-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reports')
            ->where('date', '2026-11-25')
            ->where('closed_dates', ['2026-11-25'])
            ->where('report', ['status' => 'closed', 'physical_rooms' => 6, 'sellable_rooms' => 5, 'rooms_occupied' => 3, 'arrivals' => 2, 'departures' => 1, 'payments_taken' => 820000]));

    $this->get('/reports')
        ->assertInertia(fn (Assert $page) => $page
            ->where('date', '2026-11-26')
            ->where('report.status', 'open')
            ->where('report.physical_rooms', 4)
            ->where('report.rooms_occupied', 1));

    $this->get('/reports?date=2026-11-01')->assertInertia(fn (Assert $page) => $page->where('report', null));
    $this->get('/reports?date[]=x')->assertOk()->assertInertia(fn (Assert $page) => $page->where('date', '2026-11-26'));
});

test('a report can be exported to CSV', function () {
    DailyReport::factory()->create([
        'business_date' => '2026-11-25', 'physical_rooms' => 6, 'sellable_rooms' => 5, 'rooms_occupied' => 3,
        'arrivals' => 2, 'departures' => 1, 'payments_taken' => 820000, 'closed_at' => '2026-11-25 23:30',
    ]);

    $response = $this->get('/reports/export?date=2026-11-25')->assertOk();

    expect($response->headers->get('content-type'))->toStartWith('text/csv')
        ->and($response->headers->get('content-disposition'))->toContain('daily-report-2026-11-25.csv')
        ->and($response->streamedContent())->toBe(implode("\n", [
            'Metric,Value',
            'Business date,2026-11-25',
            'Status,Closed',
            'Physical rooms,6',
            'Sellable rooms,5',
            'Rooms occupied,3',
            'Occupancy,60%',
            'Arrivals,2',
            'Departures,1',
            'Payments taken,8200.00',
        ])."\n");

    $this->get('/reports/export?date=2026-11-01')->assertNotFound();
});

test('night audit and reports are manager only', function (string $method, string $path) {
    $this->actingAs(User::factory()->create(['role' => Role::Receptionist]))
        ->{$method}($path)
        ->assertForbidden();

    expect(Property::current()->business_date->toDateString())->toBe('2026-11-26');
})->with([
    ['get', '/night-audit'],
    ['post', '/night-audit/close'],
    ['get', '/reports'],
    ['get', '/reports/export'],
]);
